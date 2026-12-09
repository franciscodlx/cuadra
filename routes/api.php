<?php

use App\Http\Controllers\AgentController;
use App\Http\Controllers\OperatorController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PoolController;
use App\Http\Controllers\SimulatorController;
use App\Http\Middleware\RequireAdminToken;
use Illuminate\Support\Facades\Route;

/*
| API de Cuadra (prefijo /api). Público: ver la bolsa y pagar un cupo. Organizador: Bearer ADMIN_TOKEN.
*/

$id = '[0-9A-Za-z]{1,64}';

Route::get('/pools/{poolId}', [PoolController::class, 'show'])->where('poolId', $id)->name('pools.show');
Route::get('/pools/{poolId}/events', [PoolController::class, 'events'])->where('poolId', $id)->name('pools.events');
Route::get('/pools/{poolId}/slots/{slotId}', [PoolController::class, 'slot'])->where(['poolId' => $id, 'slotId' => $id])->name('pools.slot');
Route::post('/pools/{poolId}/payments', [PaymentController::class, 'store'])
    ->where('poolId', $id)
    ->middleware('throttle:payments')
    ->name('pools.payments.store');
Route::get('/payments/{paymentRequestId}', [PaymentController::class, 'show'])->where('paymentRequestId', $id)->name('payments.show');
Route::post('/simulator/payments', [SimulatorController::class, 'pay'])
    ->middleware('throttle:payments')
    ->name('simulator.pay');

Route::middleware(RequireAdminToken::class)->group(function () use ($id): void {
    Route::get('/pools', [PoolController::class, 'index'])->name('pools.index');
    Route::post('/pools', [PoolController::class, 'store'])->name('pools.store');
    Route::get('/pools/{poolId}/admin', [PoolController::class, 'organizer'])->where('poolId', $id)->name('pools.organizer');
    Route::post('/pools/{poolId}/close', [PoolController::class, 'close'])->where('poolId', $id)->name('pools.close');
    Route::post('/pools/{poolId}/invoices', [PoolController::class, 'addInvoice'])->where('poolId', $id)->name('pools.invoices.store');
    Route::post('/pools/{poolId}/meals/serve', [PoolController::class, 'serveMeal'])->where('poolId', $id)->name('pools.meals.serve');
    Route::post('/operator/reconcile', [OperatorController::class, 'reconcile'])->name('operator.reconcile');
    Route::get('/operator/webhooks', [OperatorController::class, 'webhooks'])->name('operator.webhooks');
    Route::get('/operator/health', [OperatorController::class, 'health'])->name('operator.health');

    // Muse (ADR 0008): propone, no crea. La tarjeta se guarda solo cuando quien organiza la confirma.
    Route::post('/agent/assist', [AgentController::class, 'assist'])->middleware('throttle:agent')->name('agent.assist');
    Route::post('/pools/{poolId}/dedication/draft', [AgentController::class, 'draftDedication'])
        ->where('poolId', $id)
        ->middleware('throttle:agent')
        ->name('pools.dedication.draft');
    Route::put('/pools/{poolId}/dedication', [AgentController::class, 'dedicate'])->where('poolId', $id)->name('pools.dedication');
});
