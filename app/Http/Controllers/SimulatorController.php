<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Errors\NotFound;
use App\Application\Ports\PaymentRequestRepository;
use App\Http\Requests\SimulatePaymentRequest;
use App\Infrastructure\Queue\SimulatePaymentJob;
use App\Providers\CuadraServiceProvider;
use Illuminate\Http\JsonResponse;

/** Solo en modo simulador: «paga» un cobro emitido, como lo haría el banco. En live responde 404. */
final class SimulatorController
{
    public function pay(SimulatePaymentRequest $request, PaymentRequestRepository $requests): JsonResponse
    {
        abort_if(CuadraServiceProvider::isLive(), 404);
        $ref = $request->string('ref')->toString();
        if ($ref === '') {
            // Desde la web basta el id del cobro (QR → codiQrId, notificación → transacción, liga → su id).
            $id = $request->string('paymentRequestId')->toString();
            $payment = $requests->find($id) ?? throw NotFound::of('el cobro', $id);
            $ref = (string) ($payment->codiQrId ?? $payment->providerTransactionId ?? $payment->paymentLinkId);
        }
        SimulatePaymentJob::dispatch(
            $ref,
            $request->filled('amount') ? $request->float('amount') : null,
            $request->filled('deliveries') ? $request->integer('deliveries') : 1,
        );

        return response()->json(['queued' => true], 202);
    }
}
