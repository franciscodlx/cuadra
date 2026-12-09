<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Money;

final readonly class CodiCharge
{
    /** @param array<string, string> $metadata Regresa en el webhook como metadata.externalMetadata. */
    public function __construct(
        public Money $amount,
        public string $concept,
        public string $numRef,
        public int $expiresInSeconds,
        public array $metadata,
    ) {}
}
