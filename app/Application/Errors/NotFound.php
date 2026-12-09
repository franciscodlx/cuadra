<?php

declare(strict_types=1);

namespace App\Application\Errors;

final class NotFound extends \RuntimeException
{
    public static function of(string $what, string $id): self
    {
        return new self("No existe {$what} {$id}");
    }
}
