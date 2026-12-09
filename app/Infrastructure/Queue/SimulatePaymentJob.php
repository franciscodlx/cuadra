<?php

declare(strict_types=1);

namespace App\Infrastructure\Queue;

use App\Infrastructure\Pey\PeySimulator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * «Paga» en el simulador desde la cola, como haría el banco: el webhook llega por HTTP al
 * endpoint real en otro proceso (así `php artisan serve` no se bloquea llamándose a sí mismo).
 */
final class SimulatePaymentJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly string $ref,
        public readonly ?float $amountPesos = null,
        public readonly int $deliveries = 1,
    ) {}

    public function handle(PeySimulator $simulator): void
    {
        $result = $simulator->pay($this->ref, $this->amountPesos, $this->deliveries);
        // Un aviso que no llega no rompe nada (la conciliación lo encuentra en ≤ 30 s), pero debe verse.
        $failed = array_filter($result['statuses'], fn (int $status): bool => $status < 200 || $status >= 300);
        if ($failed !== []) {
            Log::warning('El simulador no pudo entregar el aviso; lo encontrará la conciliación', [
                'ref' => $this->ref,
                'statuses' => $result['statuses'],
            ]);
        }
    }
}
