<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Application\UseCases\OpenPoolCommand;
use App\Domain\Money;
use App\Domain\PoolKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Montos en pesos en la API; en centavos (Money) desde aquí hacia adentro. */
final class OpenPoolRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(PoolKind::class)],
            'title' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'total' => ['required_if:kind,split', 'nullable', 'numeric', 'min:1', 'max:1000000'],
            'goal' => ['required_if:kind,gift', 'nullable', 'numeric', 'min:1', 'max:1000000'],
            'seats' => ['required_if:kind,workshop', 'nullable', 'integer', 'min:1', 'max:200'],
            'price' => ['required_if:kind,workshop,meals', 'nullable', 'numeric', 'min:1', 'max:100000'],
            'holdMinutes' => ['nullable', 'integer', 'min:1', 'max:60'],
            'people' => ['required_if:kind,split', 'array', 'max:50'],
            'people.*.name' => ['required', 'string', 'max:60'],
            'people.*.amount' => ['nullable', 'numeric', 'min:0.01', 'max:1000000'],
            'invoices' => ['required_if:kind,invoices', 'array', 'max:200'],
            'invoices.*.folio' => ['required', 'string', 'max:60'],
            'invoices.*.customer' => ['nullable', 'string', 'max:140'],
            'invoices.*.amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
        ];
    }

    public function toCommand(): OpenPoolCommand
    {
        $money = fn (string $key): ?Money => $this->filled($key) ? Money::fromPesos($this->float($key)) : null;
        /** @var list<array{name: string, amount?: mixed}> $people */
        $people = array_values((array) $this->input('people', []));
        /** @var list<array{folio: string, customer?: ?string, amount: mixed}> $invoices */
        $invoices = array_values((array) $this->input('invoices', []));

        return new OpenPoolCommand(
            kind: PoolKind::from($this->string('kind')->toString()),
            title: $this->string('title')->trim()->toString(),
            description: $this->filled('description') ? $this->string('description')->trim()->toString() : null,
            total: $money('total'),
            goal: $money('goal'),
            seats: $this->filled('seats') ? $this->integer('seats') : null,
            unitPrice: $money('price'),
            holdMinutes: $this->filled('holdMinutes') ? $this->integer('holdMinutes') : null,
            people: array_map(fn (array $p): array => [
                'name' => (string) $p['name'],
                'amount' => isset($p['amount']) && is_numeric($p['amount']) ? Money::fromPesos($p['amount']) : null,
            ], $people),
            invoices: array_map(fn (array $i): array => [
                'folio' => (string) $i['folio'],
                'customer' => isset($i['customer']) ? (string) $i['customer'] : null,
                'amount' => Money::fromPesos(is_numeric($i['amount']) ? $i['amount'] : 0),
            ], $invoices),
        );
    }
}
