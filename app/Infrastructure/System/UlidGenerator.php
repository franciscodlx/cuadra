<?php

declare(strict_types=1);

namespace App\Infrastructure\System;

use App\Application\Ports\IdGenerator;
use Illuminate\Support\Str;

final class UlidGenerator implements IdGenerator
{
    public function newId(): string
    {
        return strtolower((string) Str::ulid());
    }

    public function numericRef(): string
    {
        return (string) random_int(1_000_000, 9_999_999);
    }
}
