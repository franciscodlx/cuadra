<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Ports\Clock;
use App\Application\Ports\LedgerEntry;
use App\Application\Ports\SlotDirectory;
use App\Application\Ports\StrayPaymentRepository;
use App\Application\Ports\VerifiedNotification;
use App\Application\Reconciliation\RuleMatcher;
use App\Domain\Money;
use App\Domain\PaymentChannel;
use App\Domain\StrayPayment;

/**
 * A dónde va el dinero confirmado que no casó con ningún cobro (ADR 0010). Nunca se pierde de vista:
 *  - si su referencia de 7 dígitos identifica a UN cupo abierto y no excede lo que falta → se aplica solo
 *    («facturas que se concilian solas»), por el mismo PaymentApplier (libro por transactionId);
 *  - si no, queda como «pago sin dueño» para que quien organiza lo asigne con sugerencias.
 * Se llama dentro de la UnitOfWork del aviso.
 */
final readonly class StrayPaymentRouter
{
    public function __construct(
        private StrayPaymentRepository $strays,
        private SlotDirectory $slots,
        private PaymentApplier $applier,
        private RuleMatcher $rules,
        private Clock $clock,
    ) {}

    public function route(
        VerifiedNotification $notification,
        string $transactionId,
        Money $amount,
        PaymentChannel $channel,
        \DateTimeImmutable $paidAt,
        string $reason,
        bool $mayAutoApply,
    ): ApplyResult {
        $stray = StrayPayment::arrived(
            $transactionId, $amount, $channel, $paidAt,
            $notification->numRef, $notification->concept, $notification->trackingKey, $reason, $this->clock->now(),
        );

        if ($mayAutoApply && $stray->numRef !== null) {
            $certain = $this->rules->certainByReference($stray, $this->slots->openWithReference($stray->numRef));
            if ($certain !== null) {
                $result = $this->applier->applyToSlot(
                    $certain->poolId, $certain->slotId,
                    new ConfirmedPayment($transactionId, $amount, $channel, $paidAt),
                    LedgerEntry::SOURCE_REFERENCE,
                );
                if ($result->outcome === 'applied') {
                    $stray->assign($certain->poolId, $certain->slotId, 'por referencia', $this->clock->now());
                    $this->strays->recordOnce($stray);

                    return new ApplyResult('applied', $result->events, $certain->poolId);
                }
                if ($result->outcome === 'duplicate') {
                    return $result;
                }
            }
        }

        return new ApplyResult($this->strays->recordOnce($stray) ? 'stray' : 'duplicate');
    }
}
