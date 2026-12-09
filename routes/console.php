<?php

use App\Application\UseCases\ExpireHolds;
use App\Application\UseCases\ReconcilePayments;
use Illuminate\Support\Facades\Schedule;

/*
| Requiere `php artisan schedule:work` (o el contenedor scheduler) corriendo.
*/

// Suelta los lugares del taller apartados que no se pagaron a tiempo.
Schedule::call(fn (ExpireHolds $expire) => $expire->execute())
    ->name('cuadra:expire-holds')
    ->everyFiveSeconds()
    ->withoutOverlapping(1);

// Red de seguridad del webhook: pregunta a Pey por pagos sin aviso (ADR 0002).
Schedule::call(fn (ReconcilePayments $reconcile) => $reconcile->execute())
    ->name('cuadra:reconcile-payments')
    ->everyThirtySeconds()
    ->withoutOverlapping(2);
