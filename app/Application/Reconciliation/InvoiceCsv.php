<?php

declare(strict_types=1);

namespace App\Application\Reconciliation;

/**
 * Lee las facturas de un CSV exportado de Excel, del sistema de facturación o de una hoja de cálculo
 * (ADR 0010): separador «,» «;» o tabulador, encabezados en español en cualquier orden (o sin
 * encabezado: folio, cliente, monto), montos como «$1,250.50» o «1.250,50». Nunca escribe: devuelve los
 * renglones válidos y los errores por renglón para que quien organiza confirme.
 */
final class InvoiceCsv
{
    public const int MAX_ROWS = 200;

    public const int MAX_BYTES = 200_000;

    private const array ALIASES = [
        'folio' => ['folio', 'factura', 'no factura', 'num factura', 'numero de factura', 'numero', 'serie folio', 'folio fiscal', 'documento'],
        'customer' => ['cliente', 'razon social', 'nombre', 'receptor', 'nombre del cliente', 'empresa'],
        'amount' => ['monto', 'importe', 'total', 'saldo', 'por cobrar', 'adeudo', 'monto total', 'importe total'],
    ];

    /**
     * @return array{rows: list<array{folio: string, customer: ?string, amount: float}>, errors: list<array{line: int, message: string}>, header: bool, delimiter: string}
     */
    public static function parse(string $csv): array
    {
        if (strlen($csv) > self::MAX_BYTES) {
            return ['rows' => [], 'errors' => [['line' => 0, 'message' => 'El archivo pesa más de 200 KB']], 'header' => false, 'delimiter' => ','];
        }
        $csv = (string) preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        if (! mb_check_encoding($csv, 'UTF-8')) {
            $csv = (string) mb_convert_encoding($csv, 'UTF-8', 'Windows-1252'); // Excel en Windows
        }
        $lines = preg_split('/\r\n|\n|\r/', $csv) ?: [];
        $first = '';
        foreach ($lines as $line) {
            if (trim($line) !== '') {
                $first = $line;
                break;
            }
        }
        $delimiter = self::delimiter($first);

        $columns = ['folio' => 0, 'customer' => 1, 'amount' => 2];
        $header = false;
        $rows = [];
        $errors = [];
        $seen = [];
        foreach ($lines as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            $cells = array_map(fn (?string $c): string => trim((string) $c), str_getcsv($line, $delimiter, '"', ''));
            $number = $index + 1;
            if (! $header && $rows === [] && $errors === [] && ($found = self::header($cells)) !== null) {
                [$columns, $header] = [$found, true];

                continue;
            }
            if (! $header && count($cells) === 2) {
                $columns = ['folio' => 0, 'customer' => null, 'amount' => 1];
            }
            if (count($rows) >= self::MAX_ROWS) {
                $errors[] = ['line' => $number, 'message' => 'Caben '.self::MAX_ROWS.' facturas por archivo; este renglón y los siguientes no se leyeron'];
                break;
            }

            $folio = (string) preg_replace('/\s+/u', ' ', $cells[$columns['folio']] ?? '');
            $customer = $columns['customer'] === null ? '' : (string) preg_replace('/\s+/u', ' ', $cells[$columns['customer']] ?? '');
            $amount = self::money($cells[$columns['amount']] ?? '', $delimiter);

            $error = match (true) {
                $folio === '' => 'Falta el folio',
                mb_strlen($folio) > 60 => 'El folio tiene más de 60 caracteres',
                mb_strlen($customer) > 140 => 'El cliente tiene más de 140 caracteres',
                $amount === null => 'No entendimos el monto «'.mb_substr($cells[$columns['amount']] ?? '', 0, 20).'»',
                $amount < 1 || $amount > 1_000_000 => 'El monto debe estar entre $1 y $1,000,000',
                isset($seen[mb_strtolower($folio)]) => "El folio {$folio} está repetido en el archivo (renglón {$seen[mb_strtolower($folio)]})",
                default => null,
            };
            if ($error !== null) {
                $errors[] = ['line' => $number, 'message' => $error];

                continue;
            }
            $seen[mb_strtolower($folio)] = $number;
            $rows[] = ['folio' => $folio, 'customer' => $customer === '' ? null : $customer, 'amount' => (float) $amount];
        }

        return ['rows' => $rows, 'errors' => $errors, 'header' => $header, 'delimiter' => $delimiter];
    }

    /** «$1,250.50», «1250», «1.250,50» (con «;» como separador, como lo exporta Excel en español). */
    public static function money(string $value, string $delimiter = ','): ?float
    {
        $v = str_replace(['$', 'MXN', 'mxn', ' ', "\u{00A0}"], '', trim($value));
        if ($v === '') {
            return null;
        }
        if (preg_match('/^\d{1,3}(\.\d{3})+,\d{1,2}$/', $v) === 1 || ($delimiter === ';' && preg_match('/^\d+,\d{1,2}$/', $v) === 1)) {
            $v = str_replace(['.', ','], ['', '.'], $v);
        } else {
            $v = str_replace(',', '', $v);
        }

        return is_numeric($v) ? round((float) $v, 2) : null;
    }

    private static function delimiter(string $line): string
    {
        $counts = ["\t" => substr_count($line, "\t"), ';' => substr_count($line, ';'), ',' => substr_count($line, ',')];
        arsort($counts);
        $best = (string) array_key_first($counts);

        return $counts[$best] > 0 ? $best : ',';
    }

    /**
     * @param  list<string>  $cells
     * @return array{folio: int, customer: ?int, amount: int}|null
     */
    private static function header(array $cells): ?array
    {
        $found = [];
        foreach ($cells as $i => $cell) {
            $name = RuleMatcher::normalize($cell);
            foreach (self::ALIASES as $field => $aliases) {
                if (! isset($found[$field]) && in_array($name, $aliases, true)) {
                    $found[$field] = $i;
                }
            }
        }
        if (! isset($found['folio'], $found['amount'])) {
            return null;
        }

        return ['folio' => $found['folio'], 'customer' => $found['customer'] ?? null, 'amount' => $found['amount']];
    }
}
