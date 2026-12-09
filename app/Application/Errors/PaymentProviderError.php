<?php

declare(strict_types=1);

namespace App\Application\Errors;

/** Pey falló o rechazó la operación. */
final class PaymentProviderError extends \RuntimeException
{
    public const string CODI_NOT_ENABLED = 'codi_not_enabled';

    public const string REJECTED = 'rejected';

    public const string UNAVAILABLE = 'unavailable';

    public function __construct(string $message, public readonly ?int $status = null, public readonly ?string $type = null)
    {
        parent::__construct($message);
    }

    /**
     * Qué tipo de falla es, para decidir qué decir y si reintentar:
     * - rechazo 4xx: reintentar no sirve (configuración o datos). Caso típico antes de la demo:
     *   «API key does not have CoDi enabled» → la cuenta aún no tiene CoDi activado.
     * - 5xx o red: Pey caído o lento, se reintenta.
     */
    public function kind(): string
    {
        if ($this->status === null || $this->status >= 500) {
            return self::UNAVAILABLE;
        }
        $text = $this->message.' '.($this->type ?? '');

        return preg_match('/codi/i', $text) === 1 && preg_match('/enabled|habilitad|activ/i', $text) === 1
            ? self::CODI_NOT_ENABLED
            : self::REJECTED;
    }
}
