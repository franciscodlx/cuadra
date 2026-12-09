<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Errors\NotFound;
use App\Application\Errors\PaymentProviderError;
use App\Application\Ports\Clock;
use App\Application\Ports\CodiAvailability;
use App\Application\Ports\CodiCharge;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\PaymentGateway;
use App\Application\Ports\PaymentLinkCharge;
use App\Application\Ports\PaymentRequestRepository;
use App\Application\Ports\PoolRepository;
use App\Application\Ports\UnitOfWork;
use App\Domain\DomainError;
use App\Domain\Money;
use App\Domain\PaymentChannel;
use App\Domain\PaymentRequest;
use App\Domain\Phone;
use App\Domain\Pool;
use App\Domain\PoolKind;
use App\Domain\Slot;

/**
 * Emite el cobro de un cupo (QR, notificación al celular o liga de pago con tarjeta).
 *
 * Orden importante para el taller: primero se aparta el lugar (en una transacción, con la regla
 * de cupo), luego se llama a Pey fuera de la transacción. Si Pey falla, el apartado se suelta en
 * ese momento: nadie se queda con un lugar bloqueado por un cobro que nunca existió.
 */
final readonly class RequestPayment
{
    /** CoDi limita el concepto a 40 caracteres. */
    public const int CONCEPT_MAX = 40;

    public function __construct(
        private PoolRepository $pools,
        private PaymentRequestRepository $requests,
        private PaymentGateway $gateway,
        private IdGenerator $ids,
        private Clock $clock,
        private UnitOfWork $uow,
        private AfterCommit $afterCommit,
        private int $chargeTtlSeconds,
        private CodiAvailability $codi,
        /** URL pública: la liga de pago regresa a la página de la bolsa. */
        private string $publicUrl = 'http://localhost',
    ) {}

    public function execute(string $poolId, PaymentIntent $intent): PaymentTicket
    {
        // Sin CoDi en la cuenta no se aparta nada ni se llama a Pey: la persona paga con tarjeta (ADR 0012).
        if ($intent->channel !== PaymentChannel::PaymentLink && ! $this->codi->available()) {
            throw new PaymentProviderError('CoDi is not enabled yet (activa CoDi en Pey o paga con tarjeta)', 403, PaymentProviderError::CODI_NOT_ENABLED);
        }
        $phone = $intent->channel === PaymentChannel::CodiPush
            ? Phone::parse($intent->phone ?? throw new DomainError('Falta el celular'))
            : null;

        /** @var array{0: Pool, 1: Slot, 2: bool} $taken */
        $taken = $this->uow->run(function () use ($poolId, $intent): array {
            $pool = $this->pools->find($poolId) ?? throw NotFound::of('la bolsa', $poolId);
            $now = $this->clock->now();
            $isNew = $intent->slotId === null;
            $slot = $isNew ? $this->openSlot($pool, $intent, $now) : $pool->payableSlot($intent->slotId, $now);
            $this->pools->save($pool);

            return [$pool, $slot, $isNew];
        });
        [$pool, $slot, $isNew] = $taken;
        $this->afterCommit->dispatch($pool->releaseEvents());

        $now = $this->clock->now();
        $amount = $slot->remaining();
        if ($intent->channel === PaymentChannel::CodiQr) {
            $existing = $this->requests->findActiveForSlot($slot->id, $intent->channel, $amount->cents, $now);
            if ($existing !== null) {
                return new PaymentTicket($existing, $slot);
            }
        }

        try {
            $request = $this->issue($pool, $slot, $amount, $intent->channel, $phone, $now);
        } catch (PaymentProviderError $e) {
            if ($isNew) {
                $this->releaseSlot($pool->id, $slot->id);
            }
            throw $e;
        }
        $this->requests->save($request);

        return new PaymentTicket($request, $slot);
    }

    private function openSlot(Pool $pool, PaymentIntent $intent, \DateTimeImmutable $now): Slot
    {
        $id = $this->ids->newId();
        $ref = $this->ids->numericRef();
        $name = $intent->name ?? throw new DomainError('Escribe tu nombre');

        return match ($pool->kind) {
            PoolKind::Gift => $pool->contribute($id, $name, $intent->amount ?? throw new DomainError('¿Cuánto quieres aportar?'), $intent->message, $ref, $now),
            PoolKind::Workshop => $pool->reserve($id, $name, $intent->units, $ref, $now),
            PoolKind::Meals => $pool->sponsor($id, $name, $intent->units, $intent->message, $ref, $now),
            PoolKind::Split, PoolKind::Invoices => throw new DomainError('Elige tu parte de la lista para pagarla'),
        };
    }

    private function issue(Pool $pool, Slot $slot, Money $amount, PaymentChannel $channel, ?Phone $phone, \DateTimeImmutable $now): PaymentRequest
    {
        $id = $this->ids->newId();
        // El cobro del apartado vence junto con el apartado: no se puede pagar un lugar que ya se soltó.
        $ttl = $this->chargeTtlSeconds;
        if ($slot->heldUntil() !== null) {
            $ttl = max(60, min($ttl, $slot->heldUntil()->getTimestamp() - $now->getTimestamp()));
        }
        $metadata = ['paymentRequestId' => $id, 'poolId' => $pool->id, 'slotId' => $slot->id];
        $charge = new CodiCharge($amount, self::concept($pool->title, $slot->reference), $slot->reference, $ttl, $metadata);

        $fields = ['codiQrId' => null, 'qrString' => null, 'transactionId' => null, 'paymentLinkId' => null, 'paymentUrl' => null];
        if ($channel === PaymentChannel::PaymentLink) {
            $poolUrl = rtrim($this->publicUrl, '/').'/b/'.rawurlencode($pool->id);
            $link = $this->gateway->createPaymentLink(new PaymentLinkCharge(
                amount: $amount,
                clientReferenceId: $id,
                successUrl: $poolUrl.'?pago='.rawurlencode($id),
                backUrl: $poolUrl,
                metadata: $metadata,
            ));
            $fields['paymentLinkId'] = $link['paymentLinkId'];
            $fields['paymentUrl'] = $link['url'];
        } elseif ($phone !== null) {
            $fields['transactionId'] = $this->gateway->sendPushNotification($charge, $phone->digits)['transactionId'];
        } else {
            $qr = $this->gateway->createQr($charge);
            $fields['codiQrId'] = $qr['codiQrId'];
            $fields['qrString'] = $qr['qrString'];
        }

        return new PaymentRequest(
            id: $id,
            poolId: $pool->id,
            slotId: $slot->id,
            channel: $channel,
            amount: $amount,
            numRef: $slot->reference,
            expiresAt: $now->modify("+{$ttl} seconds"),
            createdAt: $now,
            codiQrId: $fields['codiQrId'],
            qrString: $fields['qrString'],
            providerTransactionId: $fields['transactionId'],
            paymentLinkId: $fields['paymentLinkId'],
            paymentUrl: $fields['paymentUrl'],
            phoneMasked: $phone?->masked(),
        );
    }

    private function releaseSlot(string $poolId, string $slotId): void
    {
        $pool = $this->uow->run(function () use ($poolId, $slotId): ?Pool {
            $pool = $this->pools->find($poolId);
            $pool?->release($slotId, $this->clock->now());
            if ($pool !== null) {
                $this->pools->save($pool);
            }

            return $pool;
        });
        if ($pool !== null) {
            $this->afterCommit->dispatch($pool->releaseEvents());
        }
    }

    /** Concepto en ASCII (lo muestra la app bancaria): «Cuadra Cena de Ana #1234567». */
    public static function concept(string $title, string $reference): string
    {
        $ascii = strtr($title, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N']);
        $ascii = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^A-Za-z0-9 .,-]/', '', $ascii)));
        $suffix = " #{$reference}";

        return 'Cuadra '.rtrim(mb_substr($ascii, 0, self::CONCEPT_MAX - 7 - strlen($suffix))).$suffix;
    }
}
