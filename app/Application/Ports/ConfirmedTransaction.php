<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Money;

/** Una transacción tal como la reporta el servidor de Pey (no el webhook). */
final readonly class ConfirmedTransaction
{
    /** @param array<string, string> $externalMetadata */
    public function __construct(
        public string $id,
        public bool $paid,
        /** Monto base que recibe el negocio (sin la comisión que pudo pagar el cliente). */
        public Money $amount,
        public ?\DateTimeImmutable $paidAt,
        public array $externalMetadata,
    ) {}
}
