<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Ports\Clock;
use App\Application\Ports\ConfirmedTransaction;
use App\Application\Ports\PaymentGateway;
use App\Application\Ports\PaymentRequestRepository;
use App\Application\Ports\UnitOfWork;
use App\Domain\PaymentChannel;
use App\Domain\PaymentRequest;

/**
 * Red de seguridad del webhook (ADR 0002): pregunta a Pey por los cobros recientes y aplica lo
 * que ya esté pagado por el mismo PaymentApplier. Si el webhook llega después, el libro lo marca
 * duplicado: un cargo nunca se cumple dos veces, sin importar quién llegue primero.
 */
final readonly class ReconcilePayments
{
    /** @param (\Closure(PaymentRequest, \Throwable): void)|null $onError */
    public function __construct(
        private PaymentGateway $gateway,
        private PaymentRequestRepository $requests,
        private UnitOfWork $uow,
        private AfterCommit $afterCommit,
        private PaymentApplier $applier,
        private Clock $clock,
        private int $graceSeconds,
        private ?\Closure $onError = null,
    ) {}

    /** @return array{checked: int, applied: int, failed: int} */
    public function execute(): array
    {
        $since = $this->clock->now()->modify("-{$this->graceSeconds} seconds");
        $pending = $this->requests->listReconcilable($since);
        $result = ['checked' => count($pending), 'applied' => 0, 'failed' => 0];

        foreach ($pending as $request) {
            try {
                foreach ($this->paidTransactions($request) as $tx) {
                    if ($this->applyOne($request, $tx)) {
                        $result['applied']++;
                    }
                }
            } catch (\Throwable $error) {
                $result['failed']++;
                if ($this->onError !== null) {
                    ($this->onError)($request, $error);
                }
            }
        }

        return $result;
    }

    /** @return list<ConfirmedTransaction> */
    private function paidTransactions(PaymentRequest $request): array
    {
        if ($request->channel === PaymentChannel::CodiQr && $request->codiQrId !== null) {
            return array_values(array_filter(
                $this->gateway->listQrTransactions($request->codiQrId),
                fn (ConfirmedTransaction $t): bool => $t->paid,
            ));
        }
        if ($request->channel === PaymentChannel::PaymentLink && $request->paymentLinkId !== null) {
            return array_values(array_filter(
                $this->gateway->listPaymentLinkTransactions($request->paymentLinkId),
                fn (ConfirmedTransaction $t): bool => $t->paid,
            ));
        }
        if ($request->channel === PaymentChannel::CodiPush && $request->providerTransactionId !== null) {
            $tx = $this->gateway->getTransaction($request->providerTransactionId);

            return $tx !== null && $tx->paid ? [$tx] : [];
        }

        return [];
    }

    private function applyOne(PaymentRequest $request, ConfirmedTransaction $tx): bool
    {
        /** @var ApplyResult $result */
        $result = $this->uow->run(function () use ($request, $tx): ApplyResult {
            // Releer dentro de la transacción: el webhook pudo haberlo aplicado mientras preguntábamos.
            $current = $this->requests->find($request->id) ?? $request;

            return $this->applier->apply($current, new ConfirmedPayment(
                $tx->id, $tx->amount, $request->channel, $tx->paidAt ?? $this->clock->now(),
            ));
        });
        $this->afterCommit->dispatch($result->events);

        return $result->outcome === 'applied';
    }
}
