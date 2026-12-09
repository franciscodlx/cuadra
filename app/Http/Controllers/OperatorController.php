<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Ports\ServiceHealth;
use App\Application\Ports\WebhookInbox;
use App\Application\UseCases\DiagnosePey;
use App\Application\UseCases\ReconcilePayments;
use App\Infrastructure\Pey\CodiSwitch;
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

    public function health(ServiceHealth $health, CodiSwitch $codi, DiagnosePey $diagnose): JsonResponse
    {
        return response()->json([
            'mode' => CuadraServiceProvider::isLive() ? 'live' : 'simulator',
            'pey' => $health->last('pey'),
            'diagnosis' => $diagnose->execute()->toArray(),
            'codi' => ['available' => $codi->available(), 'mode' => $codi->mode(), 'last' => $health->last(CodiSwitch::SERVICE)],
        ]);
    }
}
