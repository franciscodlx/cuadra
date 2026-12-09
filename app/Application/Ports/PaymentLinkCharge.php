<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Money;

/** Lo que pedimos a Pey para una liga de pago. Las URL deben ser https en producción. */
final readonly class PaymentLinkCharge
{
    /** @param array<string, string> $metadata */
    public function __construct(
        public Money $amount,
        /** Regresa tal cual en el webhook: es nuestro id del cobro. */
        public string $clientReferenceId,
        public string $successUrl,
        public string $backUrl,
        public array $metadata,
    ) {}
}
