<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class SimulatePaymentRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'ref' => ['required_without:paymentRequestId', 'nullable', 'string', 'max:64'],
            'paymentRequestId' => ['required_without:ref', 'nullable', 'string', 'max:64'],
            'amount' => ['nullable', 'numeric', 'min:0.01', 'max:100000'],
            'deliveries' => ['nullable', 'integer', 'min:0', 'max:5'],
        ];
    }
}
