<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
| Las pantallas (React) llegan en la iteración 2. Por ahora: salud del servicio.
*/

Route::get('/', fn () => response()->json([
    'app' => 'Cuadra',
    'about' => 'Cuentas compartidas, conciliación y cupos que se confirman al pagar (CoDi + Pey).',
]))->name('home');

Route::get('/healthz', fn () => response()->json([
    'ok' => true,
    'db' => rescue(fn () => DB::select('select 1') !== [], false, report: false),
    'pey' => config('cuadra.pey.mode'),
    'realtime' => config('broadcasting.default'),
]))->name('healthz');
