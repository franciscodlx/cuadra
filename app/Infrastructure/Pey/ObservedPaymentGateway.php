<?php

declare(strict_types=1);

namespace App\Infrastructure\Pey;

use App\Application\Errors\PaymentProviderError;
use App\Application\Ports\CodiCharge;
use App\Application\Ports\ConfirmedTransaction;
use App\Application\Ports\PaymentGateway;
use App\Application\Ports\PaymentLinkCharge;
use App\Application\Ports\ServiceHealth;

/**
 * Decorador: anota el resultado de cada llamada a Pey para el panel «Estado de los servicios»
 * (p. ej. «CoDi aún no está activado en la cuenta»). No cambia el comportamiento.
 *
 * Los cobros CoDi (QR y aviso al celular) se anotan además como servicio «codi»: de ahí sabe CodiSwitch si la
 * cuenta ya tiene CoDi o hay que cobrar con tarjeta (ADR 0012). Un éxito de la liga no dice nada de CoDi.
 */
final readonly class ObservedPaymentGateway implements PaymentGateway
{
    /** Cobros con liga de pago (tarjeta): de aquí sabe el diagnóstico si la key tiene cuenta «stripe» (ADR 0013). */
    public const string CARD = 'card';

    public function __construct(private PaymentGateway $inner, private ServiceHealth $health) {}

    public function createQr(CodiCharge $charge): array
    {
        return $this->observeCharge(CodiSwitch::SERVICE, fn () => $this->observe(fn () => $this->inner->createQr($charge)));
    }

    public function sendPushNotification(CodiCharge $charge, string $phone): array
    {
        return $this->observeCharge(CodiSwitch::SERVICE, fn () => $this->observe(fn () => $this->inner->sendPushNotification($charge, $phone)));
    }

    public function getTransaction(string $transactionId): ?ConfirmedTransaction
    {
        return $this->observe(fn () => $this->inner->getTransaction($transactionId));
    }

    public function listQrTransactions(string $codiQrId): array
    {
        return $this->observe(fn () => $this->inner->listQrTransactions($codiQrId));
    }

    public function createPaymentLink(PaymentLinkCharge $charge): array
    {
        return $this->observeCharge(self::CARD, fn () => $this->observe(fn () => $this->inner->createPaymentLink($charge)));
    }

    public function listPaymentLinkTransactions(string $paymentLinkId): array
    {
        return $this->observe(fn () => $this->inner->listPaymentLinkTransactions($paymentLinkId));
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $call
     * @return T
     */
    private function observe(\Closure $call): mixed
    {
        try {
            $result = $call();
            $this->health->ok('pey');

            return $result;
        } catch (PaymentProviderError $e) {
            $this->health->failed('pey', $e->kind(), $e->getMessage());
            throw $e;
        }
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $call
     * @return T
     */
    private function observeCharge(string $service, \Closure $call): mixed
    {
        try {
            $result = $call();
            $this->health->ok($service);

            return $result;
        } catch (PaymentProviderError $e) {
            // Solo lo que dice algo de la cuenta; un Pey caído no apaga un método de pago.
            if (in_array($e->kind(), [PaymentProviderError::CODI_NOT_ENABLED, PaymentProviderError::PAYMENTS_NOT_ENABLED], true)) {
                $this->health->failed($service, $e->kind(), $e->getMessage());
            }
            throw $e;
        }
    }
}
