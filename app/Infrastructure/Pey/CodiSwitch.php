<?php

declare(strict_types=1);

namespace App\Infrastructure\Pey;

use App\Application\Errors\PaymentProviderError;
use App\Application\Ports\Clock;
use App\Application\Ports\CodiAvailability;
use App\Application\Ports\ServiceHealth;

/**
 * Decide si se ofrece CoDi (ADR 0012):
 * - on: siempre · off: nunca (la cuenta aún no lo tiene; solo tarjeta).
 * - auto: sí, salvo que el último cobro CoDi haya fallado porque la cuenta no lo tiene activado. Ese aviso dura
 *   `recheckSeconds`; después se vuelve a intentar con el siguiente cobro, así que en cuanto Pey lo activa se nota solo.
 *
 * No se "sondea" a Pey: crear un QR de prueba sería un objeto real en la cuenta.
 */
final readonly class CodiSwitch implements CodiAvailability
{
    public const string SERVICE = 'codi';

    public function __construct(
        private string $mode,
        private ServiceHealth $health,
        private Clock $clock,
        private int $recheckSeconds = 600,
    ) {}

    public function available(): bool
    {
        return match ($this->mode) {
            'on' => true,
            'off' => false,
            default => ! $this->recentlyNotEnabled(),
        };
    }

    public function mode(): string
    {
        return in_array($this->mode, ['on', 'off'], true) ? $this->mode : 'auto';
    }

    private function recentlyNotEnabled(): bool
    {
        $last = $this->health->last(self::SERVICE);
        $accountSaysNo = [PaymentProviderError::CODI_NOT_ENABLED, PaymentProviderError::PAYMENTS_NOT_ENABLED];
        if ($last === null || $last['ok'] || ! in_array($last['kind'], $accountSaysNo, true)) {
            return false;
        }
        $at = \DateTimeImmutable::createFromFormat(DATE_ATOM, $last['at']);

        return $at !== false && $this->clock->now()->getTimestamp() - $at->getTimestamp() < $this->recheckSeconds;
    }
}
