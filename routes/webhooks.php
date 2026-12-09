<?php

use App\Http\Controllers\PeyWebhookController;
use Illuminate\Support\Facades\Route;

/*
| Webhooks de proveedores. Se cargan SIN el grupo «web»: nada de sesión, cookies ni CSRF
| (Pey no tiene token CSRF; la autenticidad la da la firma Standard Webhooks).
*/

Route::post('/webhooks/pey', PeyWebhookController::class)->name('webhooks.pey');
