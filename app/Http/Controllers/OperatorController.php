<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Ports\ServiceHealth;
use App\Application\Ports\WebhookInbox;
use App\Application\UseCases\ReconcilePayments;
use App\Providers\CuadraServiceProvider;
use Illuminate\Http\JsonResponse;

/** Panel del organizador: conciliar a mano, ver los avisos del banco y el estado de Pey. */
final class OperatorController
{
    public function reconcile(ReconcilePayments $reconcile): JsonResponse
    {
        return response()->json($reconcile->execute());
    }

    public function webhooks(WebhookInbox $inbox): JsonResponse
    {
        return response()->json(['deliveries' => $inbox->recent(50)]);
    }

    public function health(ServiceHealth $health): JsonResponse
    {
        return response()->json([
            'mode' => CuadraServiceProvider::isLive() ? 'live' : 'simulator',
            'pey' => $health->last('pey'),
        ]);
    }
}
