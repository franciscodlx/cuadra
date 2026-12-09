<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Errors\NotFound;
use App\Application\Ports\PaymentRequestRepository;
use App\Domain\Money;
use App\Http\Requests\SimulatePaymentRequest;
use App\Infrastructure\Pey\PeySimulator;
use App\Infrastructure\Queue\SimulatePaymentJob;
use App\Providers\CuadraServiceProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

    /** Un pago que llega sin cobro de Cuadra (QR viejo, referencia escrita a mano): va a «Pagos por revisar». */
    public function deposit(Request $request, PeySimulator $simulator): JsonResponse
    {
        abort_if(CuadraServiceProvider::isLive(), 404);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'concept' => ['nullable', 'string', 'max:140'],
            'numRef' => ['nullable', 'string', 'regex:/^\d{1,7}$/'],
        ]);
        $ref = $simulator->issueForeignQr(
            Money::fromPesos((float) $data['amount']),
            isset($data['concept']) ? (string) $data['concept'] : null,
            isset($data['numRef']) ? str_pad((string) $data['numRef'], 7, '0', STR_PAD_LEFT) : null,
        );
        SimulatePaymentJob::dispatch($ref);

        return response()->json(['queued' => true, 'ref' => $ref], 202);
    }
}
