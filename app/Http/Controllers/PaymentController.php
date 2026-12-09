<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\UseCases\GetPaymentStatus;
use App\Application\UseCases\RequestPayment;
use App\Http\Requests\RequestPaymentRequest;
use Illuminate\Http\JsonResponse;

final class PaymentController
{
    public function store(RequestPaymentRequest $request, string $poolId, RequestPayment $pay): JsonResponse
    {
        return response()->json($pay->execute($poolId, $request->toIntent())->toArray(), 201);
    }

    public function show(string $paymentRequestId, GetPaymentStatus $status): JsonResponse
    {
        return response()->json($status->execute($paymentRequestId));
    }
}
