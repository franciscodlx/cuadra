<?php

use App\Http\Controllers\PageController;
use App\Http\Middleware\ContentSecurityPolicy;
use App\Infrastructure\Pey\CodiSwitch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
| Pantallas (React): inicio, organizador, la bolsa en el celular (y la liga personal de un cupo),
| la pantalla de mesa/salón con el QR, el mostrador de comidas y la tarjeta colectiva del regalo.
*/

$id = '[0-9A-Za-z]{1,64}';

Route::middleware(ContentSecurityPolicy::class)->group(function () use ($id): void {
    Route::get('/', [PageController::class, 'home'])->name('home');
    Route::get('/organizar', [PageController::class, 'organizer'])->name('organizer');
    Route::get('/b/{poolId}', [PageController::class, 'pool'])->where('poolId', $id)->name('pool');
    Route::get('/b/{poolId}/c/{slotId}', [PageController::class, 'slot'])->where(['poolId' => $id, 'slotId' => $id])->name('pool.slot');
    Route::get('/mesa/{poolId}', [PageController::class, 'table'])->where('poolId', $id)->name('table');
    Route::get('/mostrador/{poolId}', [PageController::class, 'counter'])->where('poolId', $id)->name('counter');
    Route::get('/b/{poolId}/tarjeta', [PageController::class, 'card'])->where('poolId', $id)->name('card');
});

Route::get('/healthz', fn (CodiSwitch $codi) => response()->json([
    'ok' => true,
    'db' => rescue(fn () => DB::select('select 1') !== [], false, report: false),
    'pey' => config('cuadra.pey.mode'),
    // on/off: lo fijó PEY_CODI · auto-on / auto-off: lo que dijo el último cobro CoDi (ADR 0012).
    'codi' => $codi->mode() === 'auto' ? ($codi->available() ? 'auto-on' : 'auto-off') : $codi->mode(),
    'realtime' => config('broadcasting.default'),
    'agent' => config('cuadra.agent.model'),
]))->name('healthz');
