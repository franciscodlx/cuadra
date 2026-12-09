<?php

declare(strict_types=1);

namespace App\Domain;

/** Celular mexicano de 10 dígitos (lo que pide CoDi para la notificación de cobro). */
final readonly class Phone
{
    private function __construct(public string $digits) {}

    public static function parse(string $raw): self
    {
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if (strlen($digits) === 12 && str_starts_with($digits, '52')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) !== 10) {
            throw new DomainError('El celular debe tener 10 dígitos');
        }

        return new self($digits);
    }

    /** Solo los últimos 4 dígitos: es lo único que se guarda (privacidad). */
    public function masked(): string
    {
        return '••••'.substr($this->digits, -4);
    }
}
