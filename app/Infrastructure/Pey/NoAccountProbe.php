<?php

declare(strict_types=1);

namespace App\Infrastructure\Pey;

use App\Application\Ports\PaymentAccountProbe;

/** En modo simulador no hay cuenta de Pey que revisar. */
final readonly class NoAccountProbe implements PaymentAccountProbe
{
    public function keyAccepted(): ?bool
    {
        return null;
    }

    public function bankAccount(string $bankAccountId): ?array
    {
        return null;
    }
}
