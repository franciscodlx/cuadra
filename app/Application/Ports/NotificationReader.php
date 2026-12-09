<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Application\Errors\InvalidSignature;
use App\Application\Errors\MalformedNotification;

interface NotificationReader
{
    /**
     * @param  array<string, string|null>  $headers  Encabezados en minúsculas.
     *
     * @throws InvalidSignature
     * @throws MalformedNotification
     */
    public function read(string $rawBody, array $headers): VerifiedNotification;
}
