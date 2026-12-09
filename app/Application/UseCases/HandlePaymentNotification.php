<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Ports\NotificationReader;
use App\Application\Ports\PaymentGateway;
use App\Application\Ports\PaymentRequestRepository;
use App\Application\Ports\UnitOfWork;
use App\Application\Ports\VerifiedNotification;
use App\Application\Ports\WebhookInbox;
use App\Domain\PaymentRequest;

/**
 * El corazón del reto: «confirma el pago en el servidor y evita cumplir dos veces el mismo cargo».
 *
 * 1. Autentica la firma (Standard Webhooks) sobre el cuerpo crudo.
 * 2. Deduplica por webhook-id (bandeja de entrada).
 * 3. Confirma la transacción contra la API de Pey (activado por defecto).
 * 4. En UNA transacción aplica el pago con PaymentApplier (libro por transactionId).
 * 5. Publica los hechos solo después del commit.
 */
final readonly class HandlePaymentNotification
{
    public function __construct(
        private NotificationReader $reader,
        private PaymentGateway $gateway,
        private PaymentRequestRepository $requests,
        private WebhookInbox $inbox,
        private UnitOfWork $uow,
        private AfterCommit $afterCommit,
        private PaymentApplier $applier,
        private bool $confirmWithProvider,
    ) {}

    /**
     * @param  array<string, string|null>  $headers
     * @return 'applied'|'duplicate'|'ignored'|'unmatched'|'unconfirmed'
     */
    public function execute(string $rawBody, array $headers): string
    {
        $notification = $this->reader->read($rawBody, $headers);

        if ($this->inbox->has($notification->deliveryId)) {
            $this->inbox->noteRepeat($notification->deliveryId);

            return 'duplicate';
        }
        if (! $notification->isPayment) {
            $this->uow->run(fn () => $this->inbox->record($notification->deliveryId, $notification->eventType, 'ignored'));

            return 'ignored';
        }

        $amount = $notification->amount;
        $paidAt = $notification->paidAt;
        if ($this->confirmWithProvider) {
            $tx = $this->gateway->getTransaction((string) $notification->transactionId);
            // Sin registrar en la bandeja: si Pey reintenta, se vuelve a confirmar.
            if ($tx === null || ! $tx->paid) {
                return 'unconfirmed';
            }
            // Manda lo que dice el servidor de Pey, no el cuerpo del aviso.
            $amount = $tx->amount;
            $paidAt = $tx->paidAt ?? $paidAt;
        }

        /** @var ApplyResult $result */
        $result = $this->uow->run(function () use ($notification, $amount, $paidAt): ApplyResult {
            // Re-chequeo dentro de la transacción: dos entregas simultáneas no pasan ambas.
            if ($this->inbox->has($notification->deliveryId)) {
                $this->inbox->noteRepeat($notification->deliveryId);

                return new ApplyResult('duplicate');
            }
            $request = $this->match($notification);
            $applied = $request === null || $amount === null || $notification->channel === null
                ? new ApplyResult('unmatched')
                : $this->applier->apply($request, new ConfirmedPayment(
                    (string) $notification->transactionId,
                    $amount,
                    $notification->channel,
                    $paidAt ?? new \DateTimeImmutable,
                ));
            $this->inbox->record($notification->deliveryId, $notification->eventType, $applied->outcome, $request?->poolId);

            return $applied;
        });
        $this->afterCommit->dispatch($result->events);

        return $result->outcome;
    }

    /** Casa el pago con nuestro cobro: primero por metadata propia, luego por las referencias de Pey. */
    private function match(VerifiedNotification $n): ?PaymentRequest
    {
        $byMetadata = $n->externalMetadata['paymentRequestId'] ?? null;
        $candidate = ($byMetadata !== null ? $this->requests->find($byMetadata) : null)
            ?? ($n->codiQrId !== null ? $this->requests->findByCodiQrId($n->codiQrId) : null)
            ?? ($n->transactionId !== null ? $this->requests->findByProviderTransactionId($n->transactionId) : null);
        if ($candidate === null) {
            return null;
        }
        // Si la metadata dice otro cupo, alguien la alteró o es de otra app: no se aplica.
        $slotFromMetadata = $n->externalMetadata['slotId'] ?? null;
        if ($slotFromMetadata !== null && $slotFromMetadata !== $candidate->slotId) {
            return null;
        }

        return $candidate;
    }
}
