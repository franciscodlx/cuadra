<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Ports\ServiceHealth;
use App\Application\Ports\WebhookInbox;
use App\Application\UseCases\ReconcilePayments;
use App\Providers\CuadraServiceProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Panel del organizador: conciliar a mano, ver los avisos del banco y el estado de Pey. */
final class OperatorController
{
    public function reconcile(ReconcilePayments $reconcile): JsonResponse
    {
        return response()->json($reconcile->execute());
    }

    public function webhooks(Request $request, WebhookInbox $inbox): JsonResponse
    {
        $pool = $request->query('pool');

        return response()->json(['deliveries' => $inbox->recent(50, is_string($pool) && $pool !== '' ? $pool : null)]);
    }

    public function health(ServiceHealth $health): JsonResponse
    {
        return response()->json([
            'mode' => CuadraServiceProvider::isLive() ? 'live' : 'simulator',
            'pey' => $health->last('pey'),
        ]);
    }
}
