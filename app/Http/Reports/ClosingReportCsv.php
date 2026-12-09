<?php

declare(strict_types=1);

namespace App\Http\Reports;

/** El reporte de cierre como CSV que abre bien Excel en español (UTF-8 con BOM, montos en pesos). */
final class ClosingReportCsv
{
    private const array STATUS = [
        'pending' => 'Pendiente', 'held' => 'Apartado', 'partial' => 'Abonado', 'paid' => 'Pagado',
        'expired' => 'Venció', 'overflow' => 'Sin lugar',
    ];

    private const array SOURCE = ['cobro' => 'su cobro', 'referencia' => 'por referencia', 'a mano' => 'asignado a mano'];

    /** @param array<string, mixed> $report */
    public static function render(array $report): string
    {
        $out = fopen('php://temp', 'r+');
        assert($out !== false);
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Quién / folio', 'Detalle', 'Referencia', 'Estado', 'Debe', 'Pagado', 'Falta', 'Por devolver', 'Devuelto', 'Cargos de Pey'], ',', '"', '');
        /** @var list<array<string, mixed>> $rows */
        $rows = $report['rows'];
        foreach ($rows as $row) {
            /** @var list<array<string, mixed>> $charges */
            $charges = $row['charges'];
            fputcsv($out, [
                self::safe((string) $row['label']),
                self::safe((string) ($row['note'] ?? '')),
                $row['reference'],
                self::STATUS[(string) $row['status']] ?? $row['status'],
                self::pesos((int) $row['dueCents']),
                self::pesos((int) $row['paidCents']),
                self::pesos((int) $row['outstandingCents']),
                (int) $row['refundCents'] > 0 && $row['refundedAt'] === null ? self::pesos((int) $row['refundCents']) : '',
                (int) $row['refundCents'] > 0 && $row['refundedAt'] !== null ? self::pesos((int) $row['refundCents']) : '',
                implode(' · ', array_map(
                    fn (array $c): string => $c['transactionId'].' '.self::pesos((int) $c['amountCents']).' ('.(self::SOURCE[(string) $c['source']] ?? $c['source']).')',
                    $charges,
                )),
            ], ',', '"', '');
        }
        /** @var array<string, int> $t */
        $t = $report['totals'];
        fputcsv($out, [], ',', '"', '');
        foreach ([
            'Cobrado según Pey' => $t['collectedCents'], 'Por cobrar' => $t['outstandingCents'],
            'Por devolver' => $t['refundPendingCents'], 'Devuelto' => $t['refundSettledCents'], 'Te quedas con' => $t['keptCents'],
        ] as $label => $cents) {
            fputcsv($out, [$label, '', '', '', '', self::pesos($cents)], ',', '"', '');
        }
        /** @var list<array{ok: bool, label: string}> $checks */
        $checks = $report['checks'];
        foreach ($checks as $check) {
            fputcsv($out, [($check['ok'] ? '✓ ' : '✗ ').$check['label']], ',', '"', '');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    private static function pesos(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /** Evita inyección de fórmulas al abrir en Excel (=, +, -, @ al inicio). */
    private static function safe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
