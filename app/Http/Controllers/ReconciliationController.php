<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Reconciliation\InvoiceCsv;
use App\Application\UseCases\GetClosingReport;
use App\Application\UseCases\ImportInvoices;
use App\Application\UseCases\ListStrayPayments;
use App\Application\UseCases\ResolveStrayPayment;
use App\Application\UseCases\SettleRefund;
use App\Application\UseCases\SuggestStrayMatch;
use App\Domain\StrayPayment;
use App\Http\Reports\ClosingReportCsv;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Conciliación inteligente (ADR 0010): pagos sin dueño, facturas por CSV, devoluciones y cierre. */
final class ReconciliationController
{
    public function strays(ListStrayPayments $list): JsonResponse
    {
        return response()->json($list->execute());
    }

    public function suggest(string $strayId, SuggestStrayMatch $suggest): JsonResponse
    {
        return response()->json($suggest->execute($strayId));
    }

    public function assign(Request $request, string $strayId, ResolveStrayPayment $resolve): JsonResponse
    {
        $data = $request->validate([
            'poolId' => ['required', 'string', 'max:64'],
            'slotId' => ['required', 'string', 'max:64'],
        ]);

        return response()->json($resolve->assign($strayId, (string) $data['poolId'], (string) $data['slotId']));
    }

    public function dismiss(Request $request, string $strayId, ResolveStrayPayment $resolve): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:3', 'max:'.StrayPayment::MAX_NOTE]]);
        $resolve->dismiss($strayId, (string) $data['note']);

        return response()->json(['ok' => true]);
    }

    /** Lee el CSV y devuelve la vista previa. No escribe nada. */
    public function parseInvoices(Request $request): JsonResponse
    {
        $data = $request->validate(['csv' => ['required', 'string', 'max:'.InvoiceCsv::MAX_BYTES]]);

        return response()->json(InvoiceCsv::parse((string) $data['csv']));
    }

    public function importInvoices(Request $request, string $poolId, ImportInvoices $import): JsonResponse
    {
        $data = $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:'.InvoiceCsv::MAX_ROWS],
            'rows.*.folio' => ['required', 'string', 'max:60'],
            'rows.*.customer' => ['nullable', 'string', 'max:140'],
            'rows.*.amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
        ]);
        /** @var list<array{folio: string, customer?: string|null, amount: int|float|string}> $rows */
        $rows = $data['rows'];

        return response()->json($import->execute($poolId, array_map(fn (array $r): array => [
            'folio' => (string) $r['folio'],
            'customer' => isset($r['customer']) && $r['customer'] !== '' ? (string) $r['customer'] : null,
            'amount' => (float) $r['amount'],
        ], $rows)));
    }

    public function settleRefund(string $poolId, string $slotId, SettleRefund $settle): JsonResponse
    {
        $settle->execute($poolId, $slotId);

        return response()->json(['ok' => true]);
    }

    public function report(string $poolId, GetClosingReport $report): JsonResponse
    {
        return response()->json($report->execute($poolId));
    }

    public function reportCsv(string $poolId, GetClosingReport $report): Response
    {
        $data = $report->execute($poolId);
        $name = 'cierre-'.preg_replace('/[^a-z0-9]+/', '-', mb_strtolower((string) $data['pool']['title'])).'.csv';

        return response(ClosingReportCsv::render($data), 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.trim($name, '-').'"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
