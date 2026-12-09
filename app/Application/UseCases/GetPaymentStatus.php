<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Errors\NotFound;
use App\Application\Ports\PaymentRequestRepository;
use App\Application\Ports\PoolRepository;

/** El celular pregunta: ¿ya quedó mi pago? Responde con el estado del cupo, que es lo que cuenta. */
final readonly class GetPaymentStatus
{
    public function __construct(private PaymentRequestRepository $requests, private PoolRepository $pools) {}

    /** @return array<string, mixed> */
    public function execute(string $paymentRequestId): array
    {
        $request = $this->requests->find($paymentRequestId) ?? throw NotFound::of('el cobro', $paymentRequestId);
        $pool = $this->pools->find($request->poolId) ?? throw NotFound::of('la bolsa', $request->poolId);
        $slot = $pool->slot($request->slotId);

        return [
            'paymentRequestId' => $request->id,
            'poolId' => $pool->id,
            'channel' => $request->channel->value,
            'amountCents' => $request->amount->cents,
            'expiresAt' => $request->expiresAt->format(DATE_ATOM),
            'slot' => [
                'id' => $slot->id,
                'label' => $slot->label,
                'status' => $slot->status()->value,
                'paidCents' => $slot->paid()->cents,
                'remainingCents' => $slot->remaining()->cents,
            ],
        ];
    }
}
