<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Application\UseCases\PaymentIntent;
use App\Domain\Money;
use App\Domain\PaymentChannel;
use Illuminate\Foundation\Http\FormRequest;

final class RequestPaymentRequest extends FormRequest
{
    /** Canales en la API: qr (CoDi en pantalla), push (notificación al celular), link (tarjeta). */
    private const array CHANNELS = ['qr' => PaymentChannel::CodiQr, 'push' => PaymentChannel::CodiPush, 'link' => PaymentChannel::PaymentLink];

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'channel' => ['required', 'in:qr,push,link'],
            'phone' => ['required_if:channel,push', 'nullable', 'string', 'max:20'],
            'slotId' => ['nullable', 'string', 'max:64'],
            'name' => ['nullable', 'string', 'max:60'],
            'amount' => ['nullable', 'numeric', 'min:1', 'max:100000'],
            'units' => ['nullable', 'integer', 'min:1', 'max:50'],
            'message' => ['nullable', 'string', 'max:140'],
        ];
    }

    public function toIntent(): PaymentIntent
    {
        return new PaymentIntent(
            channel: self::CHANNELS[$this->string('channel')->toString()],
            slotId: $this->filled('slotId') ? $this->string('slotId')->toString() : null,
            name: $this->filled('name') ? $this->string('name')->toString() : null,
            amount: $this->filled('amount') ? Money::fromPesos($this->float('amount')) : null,
            units: $this->filled('units') ? $this->integer('units') : 1,
            message: $this->filled('message') ? $this->string('message')->toString() : null,
            phone: $this->filled('phone') ? $this->string('phone')->toString() : null,
        );
    }
}
