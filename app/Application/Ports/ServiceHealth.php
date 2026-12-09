<?php

declare(strict_types=1);

namespace App\Application\Ports;

/**
 * Último resultado de cada servicio externo (pey, narrator, illustrator), para el panel del operador.
 * Los detalles nunca llevan secretos: solo el tipo de falla y un mensaje corto.
 */
interface ServiceHealth
{
    public function ok(string $service): void;

    public function failed(string $service, string $kind, string $message): void;

    /** @return array{ok: bool, kind: ?string, message: ?string, at: string}|null */
    public function last(string $service): ?array;
}
