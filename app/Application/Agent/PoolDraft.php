<?php

declare(strict_types=1);

namespace App\Application\Agent;

use App\Application\UseCases\OpenPoolCommand;
use App\Domain\Money;
use App\Domain\PoolKind;

/**
 * Valida una propuesta que viene del modelo (datos no confiables) con los mismos límites que el
 * formulario del organizador (OpenPoolRequest) y la normaliza a la forma de `POST /api/pools`
 * (montos en pesos). Las reglas de negocio finas las revisa el dominio con OpenPool::preview.
 */
final readonly class PoolDraft
{
    /**
     * @param  array<string, mixed>  $proposal  forma de POST /api/pools, montos en pesos
     * @param  list<string>  $errors
     */
    private function __construct(
        public array $proposal,
        public array $errors,
        public ?OpenPoolCommand $command,
    ) {}

    /** @param array<string, mixed> $input */
    public static function check(array $input): self
    {
        $errors = [];
        $kind = PoolKind::tryFrom(is_string($input['kind'] ?? null) ? $input['kind'] : '');
        if ($kind === null) {
            return new self([], ['kind debe ser split, gift, workshop, invoices o meals'], null);
        }
        $title = self::text($input['title'] ?? null);
        if ($title === '' || mb_strlen($title) > 80) {
            $errors[] = 'title es obligatorio, de 1 a 80 caracteres';
        }
        $description = self::text($input['description'] ?? null);
        if (mb_strlen($description) > 500) {
            $errors[] = 'description puede tener hasta 500 caracteres';
        }
        $proposal = ['kind' => $kind->value, 'title' => mb_substr($title, 0, 80)];
        if ($description !== '') {
            $proposal['description'] = mb_substr($description, 0, 500);
        }

        $total = $goal = $price = null;
        $seats = $hold = null;
        $people = $invoices = [];
        switch ($kind) {
            case PoolKind::Split:
                $total = self::amount($input['total'] ?? null, 'total', 1_000_000, $errors);
                $rawPeople = is_array($input['people'] ?? null) ? array_values($input['people']) : [];
                if (count($rawPeople) < 2 || count($rawPeople) > 50) {
                    $errors[] = 'people debe tener entre 2 y 50 personas';
                }
                foreach (array_slice($rawPeople, 0, 50) as $i => $p) {
                    $name = self::text(is_array($p) ? ($p['name'] ?? null) : $p);
                    if ($name === '' || mb_strlen($name) > 60) {
                        $errors[] = "people[{$i}].name es obligatorio, hasta 60 caracteres";

                        continue;
                    }
                    $amount = is_array($p) && ($p['amount'] ?? null) !== null
                        ? self::amount($p['amount'], "people[{$i}].amount", 1_000_000, $errors, 0.01)
                        : null;
                    $people[] = ['name' => $name, 'amount' => $amount];
                }
                $proposal += [
                    'total' => $total?->toPesos(),
                    'people' => array_map(fn (array $p): array => array_filter(
                        ['name' => $p['name'], 'amount' => $p['amount']?->toPesos()],
                        fn (mixed $v): bool => $v !== null,
                    ), $people),
                ];
                break;
            case PoolKind::Gift:
                $goal = self::amount($input['goal'] ?? null, 'goal', 1_000_000, $errors);
                $proposal['goal'] = $goal?->toPesos();
                break;
            case PoolKind::Workshop:
                $seats = self::integer($input['seats'] ?? null, 'seats', 1, 200, $errors);
                $price = self::amount($input['price'] ?? null, 'price', 100_000, $errors);
                $hold = ($input['holdMinutes'] ?? null) === null ? null : self::integer($input['holdMinutes'], 'holdMinutes', 1, 60, $errors);
                $proposal += array_filter(['seats' => $seats, 'price' => $price?->toPesos(), 'holdMinutes' => $hold], fn (mixed $v): bool => $v !== null);
                break;
            case PoolKind::Invoices:
                $rawInvoices = is_array($input['invoices'] ?? null) ? array_values($input['invoices']) : [];
                if ($rawInvoices === [] || count($rawInvoices) > 200) {
                    $errors[] = 'invoices debe tener entre 1 y 200 facturas';
                }
                foreach (array_slice($rawInvoices, 0, 200) as $i => $inv) {
                    $inv = is_array($inv) ? $inv : [];
                    $folio = self::text($inv['folio'] ?? null);
                    $customer = self::text($inv['customer'] ?? null);
                    $amount = self::amount($inv['amount'] ?? null, "invoices[{$i}].amount", 1_000_000, $errors);
                    if ($folio === '' || mb_strlen($folio) > 60) {
                        $errors[] = "invoices[{$i}].folio es obligatorio, hasta 60 caracteres";
                    } elseif ($amount !== null) {
                        $invoices[] = ['folio' => $folio, 'customer' => $customer === '' ? null : mb_substr($customer, 0, 140), 'amount' => $amount];
                    }
                }
                $proposal['invoices'] = array_map(fn (array $i): array => array_filter(
                    ['folio' => $i['folio'], 'customer' => $i['customer'], 'amount' => $i['amount']->toPesos()],
                    fn (mixed $v): bool => $v !== null,
                ), $invoices);
                break;
            case PoolKind::Meals:
                $price = self::amount($input['price'] ?? null, 'price', 100_000, $errors);
                $proposal['price'] = $price?->toPesos();
                break;
        }

        if ($errors !== []) {
            return new self($proposal, $errors, null);
        }

        return new self($proposal, [], new OpenPoolCommand(
            kind: $kind,
            title: $title,
            description: $description === '' ? null : $description,
            total: $total,
            goal: $goal,
            seats: $seats,
            unitPrice: $price,
            holdMinutes: $hold,
            people: $people,
            invoices: $invoices,
        ));
    }

    public function isValid(): bool
    {
        return $this->command !== null;
    }

    /** Acepta 1500, 1500.5, "1500", "$1,500.50". */
    public static function pesos(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return is_finite((float) $value) ? (float) $value : null;
        }
        if (! is_string($value)) {
            return null;
        }
        $clean = str_replace([',', '$', ' ', 'MXN', 'mxn'], '', trim($value));

        return is_numeric($clean) ? (float) $clean : null;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : '';
    }

    /** @param list<string> $errors */
    private static function amount(mixed $value, string $field, int $max, array &$errors, float $min = 1): ?Money
    {
        $pesos = self::pesos($value);
        if ($pesos === null || $pesos < $min || $pesos > $max) {
            $errors[] = "{$field} debe ser un monto en pesos entre {$min} y {$max}";

            return null;
        }

        return Money::fromPesos(round($pesos, 2));
    }

    /** @param list<string> $errors */
    private static function integer(mixed $value, string $field, int $min, int $max, array &$errors): ?int
    {
        $n = self::pesos($value);
        if ($n === null || floor($n) !== $n || $n < $min || $n > $max) {
            $errors[] = "{$field} debe ser un entero entre {$min} y {$max}";

            return null;
        }

        return (int) $n;
    }
}
