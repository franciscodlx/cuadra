<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

/** Conversión entre segundos Unix (columnas) y fechas del dominio. */
final class Time
{
    public static function toDb(?\DateTimeImmutable $at): ?int
    {
        return $at?->getTimestamp();
    }

    public static function fromDb(mixed $seconds): ?\DateTimeImmutable
    {
        return $seconds === null ? null : (new \DateTimeImmutable('@'.(int) $seconds))->setTimezone(new \DateTimeZone('UTC'));
    }

    public static function required(mixed $seconds): \DateTimeImmutable
    {
        return self::fromDb($seconds) ?? throw new \UnexpectedValueException('Fecha requerida vacía');
    }
}
