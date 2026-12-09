<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Ports\PoolRepository;
use App\Application\UseCases\AddInvoice;
use App\Application\UseCases\ClosePool;
use App\Application\UseCases\GetPoolView;
use App\Application\UseCases\OpenPool;
use App\Application\UseCases\ServeMeal;
use App\Domain\Money;
use App\Http\Requests\OpenPoolRequest;
use App\Infrastructure\Events\PoolEventFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PoolController
{
    public function index(PoolRepository $pools): JsonResponse
    {
        return response()->json(['pools' => $pools->recent(50)]);
    }

    public function store(OpenPoolRequest $request, OpenPool $open, GetPoolView $view): JsonResponse
    {
        $pool = $open->execute($request->toCommand());

        return response()->json($view->execute($pool->id, organizer: true), 201);
    }

    public function show(string $poolId, GetPoolView $view, PoolEventFeed $feed): JsonResponse
    {
        return response()->json([...$view->execute($poolId), 'lastSequence' => $feed->lastSequence($poolId)]);
    }

    public function organizer(string $poolId, GetPoolView $view, PoolEventFeed $feed): JsonResponse
    {
        return response()->json([...$view->execute($poolId, organizer: true), 'lastSequence' => $feed->lastSequence($poolId)]);
    }

    public function slot(string $poolId, string $slotId, GetPoolView $view): JsonResponse
    {
        return response()->json($view->slotOf($poolId, $slotId));
    }

    public function events(Request $request, string $poolId, PoolEventFeed $feed): JsonResponse
    {
        return response()->json(['events' => $feed->after($poolId, max(0, $request->integer('after')))]);
    }

    public function close(string $poolId, ClosePool $close, GetPoolView $view): JsonResponse
    {
        $close->execute($poolId);

        return response()->json($view->execute($poolId, organizer: true));
    }

    public function addInvoice(Request $request, string $poolId, AddInvoice $add): JsonResponse
    {
        $data = $request->validate([
            'folio' => ['required', 'string', 'max:60'],
            'customer' => ['nullable', 'string', 'max:140'],
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
        ]);
        $slot = $add->execute($poolId, (string) $data['folio'], isset($data['customer']) ? (string) $data['customer'] : null, Money::fromPesos($data['amount']));

        return response()->json(['slotId' => $slot->id, 'reference' => $slot->reference], 201);
    }

    public function serveMeal(string $poolId, ServeMeal $serve): JsonResponse
    {
        return response()->json($serve->execute($poolId));
    }
}
