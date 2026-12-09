<?php

declare(strict_types=1);

namespace App\Application\Ports;

/**
 * Preguntas de solo lectura a Pey sobre la cuenta, para el diagnóstico (ADR 0013). Nunca crea nada: ni QR de prueba
 * ni ligas, porque en Pey todo objeto es real.
 */
interface PaymentAccountProbe
{
    /** true: Pey acepta la key · false: la rechaza (401/403) · null: no se pudo saber (Pey no respondió). */
    public function keyAccepted(): ?bool;

    /**
     * Estado CoDi de la cuenta bancaria registrada en Pey (GET /bank-account/{id}).
     *
     * @return array{codiStatus: string, errorMessage: ?string}|null null si no existe o no se pudo leer.
     */
    public function bankAccount(string $bankAccountId): ?array;
}
