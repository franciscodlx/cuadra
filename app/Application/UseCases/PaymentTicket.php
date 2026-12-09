<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\PaymentRequest;
use App\Domain\Slot;

/** Lo que el celular necesita para pagar: el cobro emitido y el cupo que cubrirá. */
final readonly class PaymentTicket
{
    public function __construct(public PaymentRequest $request, public Slot $slot) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'paymentRequestId' => $this->request->id,
            'poolId' => $this->request->poolId,
            'channel' => $this->request->channel->value,
            'slot' => [
                'id' => $this->slot->id,
                'label' => $this->slot->label,
                'units' => $this->slot->units,
                'status' => $this->slot->status()->value,
                'heldUntil' => $this->slot->heldUntil()?->format(DATE_ATOM),
            ],
            'amountCents' => $this->request->amount->cents,
            'amountLabel' => $this->request->amount->format(),
            'qrString' => $this->request->qrString,
            'codiQrId' => $this->request->codiQrId,
            'phone' => $this->request->phoneMasked,
            'paymentUrl' => $this->request->paymentUrl,
            'numRef' => $this->request->numRef,
            'expiresAt' => $this->request->expiresAt->format(DATE_ATOM),
        ];
    }
}
