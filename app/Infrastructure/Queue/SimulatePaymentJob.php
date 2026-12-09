<?php

declare(strict_types=1);

namespace App\Infrastructure\Queue;

use App\Infrastructure\Pey\PeySimulator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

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
        $simulator->pay($this->ref, $this->amountPesos, $this->deliveries);
    }
}
