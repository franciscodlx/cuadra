<?php

declare(strict_types=1);

namespace App\Infrastructure\System;

use App\Application\Ports\Clock;
use Illuminate\Support\Facades\Date;

/** Respeta Carbon::setTestNow / $this->travel() en las pruebas. */
final class SystemClock implements Clock
{
    public function now(): \DateTimeImmutable
    {
        return Date::now()->toDateTimeImmutable()->setTimezone(new \DateTimeZone('UTC'));
    }
}
