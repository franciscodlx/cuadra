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
 * 4. En UNA transacción aplica el pago con PaymentApplier (libro por transactionId). Si no casa con
 *    ningún cobro, el dinero no se pierde: StrayPaymentRouter lo aplica por su referencia o lo deja
 *    como «pago sin dueño» para quien organiza (ADR 0010).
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
        private StrayPaymentRouter $strays,
        private bool $confirmWithProvider,
    ) {}

    /**
     * @param  array<string, string|null>  $headers
     * @return 'applied'|'duplicate'|'ignored'|'unmatched'|'unconfirmed'|'stray'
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
            [$request, $reason] = $this->match($notification);
            $applied = match (true) {
                $amount === null || $notification->channel === null || $notification->transactionId === null => new ApplyResult('unmatched'),
                $request !== null => $this->applier->apply($request, new ConfirmedPayment(
                    $notification->transactionId,
                    $amount,
                    $notification->channel,
                    $paidAt ?? new \DateTimeImmutable,
                )),
                default => $this->strays->route(
                    $notification,
                    $notification->transactionId,
                    $amount,
                    $notification->channel,
                    $paidAt ?? new \DateTimeImmutable,
                    $reason,
                    // Con metadata de Cuadra que no coincide, alguien la alteró: lo decide una persona.
                    mayAutoApply: ! isset($notification->externalMetadata['paymentRequestId']) && ! isset($notification->externalMetadata['slotId']),
                ),
            };
            $this->inbox->record($notification->deliveryId, $notification->eventType, $applied->outcome, $request->poolId ?? $applied->poolId);

            return $applied;
        });
        $this->afterCommit->dispatch($result->events);

        return $result->outcome;
    }

    /**
     * Casa el pago con nuestro cobro: primero por metadata propia, luego por las referencias de Pey.
     *
     * @return array{0: ?PaymentRequest, 1: string} El cobro, o por qué no casó (lo lee quien organiza).
     */
    private function match(VerifiedNotification $n): array
    {
        $byMetadata = $n->externalMetadata['paymentRequestId'] ?? null;
        $candidate = ($byMetadata !== null ? $this->requests->find($byMetadata) : null)
            ?? ($n->codiQrId !== null ? $this->requests->findByCodiQrId($n->codiQrId) : null)
            ?? ($n->transactionId !== null ? $this->requests->findByProviderTransactionId($n->transactionId) : null);
        if ($candidate === null) {
            return [null, match (true) {
                $byMetadata !== null || isset($n->externalMetadata['slotId']) => 'Su metadata no coincide con ningún cobro de Cuadra',
                $n->codiQrId !== null => 'Llegó por un QR que Cuadra no emitió (¿uno viejo o impreso?)',
                default => 'Llegó sin un cobro de Cuadra que lo identifique',
            }];
        }
        // Si la metadata dice otro cupo, alguien la alteró o es de otra app: no se aplica.
        $slotFromMetadata = $n->externalMetadata['slotId'] ?? null;
        if ($slotFromMetadata !== null && $slotFromMetadata !== $candidate->slotId) {
            return [null, 'La metadata apunta a otro cupo que su cobro: revisa antes de asignarlo'];
        }

        return [$candidate, ''];
    }
}
