<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Errors\NotFound;
use App\Application\Ports\Clock;
use App\Application\Ports\LedgerEntry;
use App\Application\Ports\PoolRepository;
use App\Application\Ports\StrayPaymentRepository;
use App\Application\Ports\UnitOfWork;
use App\Domain\DomainError;
use App\Domain\PoolStatus;
use App\Domain\SlotStatus;
use App\Domain\StrayPayment;
use App\Domain\StrayStatus;

/**
 * Quien organiza decide qué hacer con un pago sin dueño (ADR 0010):
 *  - asignarlo a un cupo abierto → se aplica por PaymentApplier (libro por transactionId: una sola vez);
 *  - o descartarlo con una nota («no es nuestro, lo devolví»).
 */
final readonly class ResolveStrayPayment
{
    public function __construct(
        private StrayPaymentRepository $strays,
        private PoolRepository $pools,
        private PaymentApplier $applier,
        private UnitOfWork $uow,
        private AfterCommit $afterCommit,
        private Clock $clock,
    ) {}

    /** @return array<string, mixed> El cupo que recibió el dinero. */
    public function assign(string $strayId, string $poolId, string $slotId): array
    {
        /** @var ApplyResult $result */
        $result = $this->uow->run(function () use ($strayId, $poolId, $slotId): ApplyResult {
            $stray = $this->pending($strayId);
            $pool = $this->pools->find($poolId) ?? throw NotFound::of('la bolsa', $poolId);
            if ($pool->status() !== PoolStatus::Open) {
                throw new DomainError('Esa bolsa ya no recibe pagos');
            }
            if (! $pool->hasSlot($slotId)) {
                throw NotFound::of('el cupo', $slotId);
            }
            $status = $pool->slot($slotId)->status();
            if (! $status->acceptsPayment() || $status === SlotStatus::Expired) {
                throw new DomainError('Ese cupo ya no espera dinero: elige otro');
            }

            $result = $this->applier->applyToSlot($poolId, $slotId, new ConfirmedPayment(
                $stray->id, $stray->amount, $stray->channel, $stray->paidAt,
            ), LedgerEntry::SOURCE_MANUAL);
            if ($result->outcome !== 'applied') {
                throw new DomainError('Ese pago ya estaba aplicado');
            }
            $stray->assign($poolId, $slotId, 'a mano', $this->clock->now());
            $this->strays->save($stray);

            return $result;
        });
        $this->afterCommit->dispatch($result->events);

        return ['poolId' => $poolId, 'slotId' => $slotId];
    }

    public function dismiss(string $strayId, string $note): void
    {
        $this->uow->run(function () use ($strayId, $note): void {
            $stray = $this->pending($strayId);
            $stray->dismiss($note, $this->clock->now());
            $this->strays->save($stray);
        });
    }

    private function pending(string $strayId): StrayPayment
    {
        $stray = $this->strays->find($strayId) ?? throw NotFound::of('el pago', $strayId);
        if ($stray->status() !== StrayStatus::Pending) {
            throw new DomainError('Este pago ya se resolvió');
        }

        return $stray;
    }
}
