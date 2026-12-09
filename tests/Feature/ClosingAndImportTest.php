<?php

use App\Application\UseCases\ExpireHolds;
use Illuminate\Support\Facades\DB;

it('importa facturas desde un CSV: vista previa sin escribir, luego todo en una transacción', function () {
    $pool = openPool('invoices');
    $csv = "Folio;Cliente;Importe\nF-102;Café Raíz;950,00\nF-201;Taller Ruiz;1.250,50\nF-202;;300\n;sin folio;10";

    $preview = test()->postJson('/api/invoices/parse', ['csv' => $csv], admin())->assertOk()->json();
    expect($preview['rows'])->toHaveCount(3)
        ->and($preview['errors'])->toBe([['line' => 5, 'message' => 'Falta el folio']])
        ->and(DB::table('slots')->where('pool_id', $pool['id'])->count())->toBe(2);

    $out = test()->postJson("/api/pools/{$pool['id']}/invoices/import", ['rows' => $preview['rows']], admin())->assertOk()->json();
    expect($out)->toBe(['added' => ['F-201', 'F-202'], 'skipped' => ['F-102']])
        ->and(slotNamed($pool['id'], 'F-201'))->toMatchArray(['dueCents' => 125050, 'note' => 'Taller Ruiz'])
        ->and(preg_match('/^\d{7}$/', slotNamed($pool['id'], 'F-202')['reference']))->toBe(1);

    // Importar dos veces el mismo archivo no duplica.
    expect(test()->postJson("/api/pools/{$pool['id']}/invoices/import", ['rows' => $preview['rows']], admin())->json('added'))->toBe([]);
});

it('importar a una bolsa que no es de facturas se niega; sin token, 401', function () {
    $pool = openPool('split');
    test()->postJson("/api/pools/{$pool['id']}/invoices/import", ['rows' => [['folio' => 'A', 'amount' => 10]]], admin())->assertStatus(422);
    test()->postJson('/api/invoices/parse', ['csv' => 'F-1,10'])->assertStatus(401);
});

it('el reporte de cierre cuadra: banco = cupos, con devolución pendiente y luego resuelta', function () {
    $pool = openPool('workshop', ['seats' => 1, 'holdMinutes' => 1]);
    $tere = payFor($pool['id'], ['name' => 'Tere'])->assertCreated()->json();
    $this->travel(2)->minutes();
    app(ExpireHolds::class)->execute();
    payAndSettle($pool['id'], ['name' => 'Iván']);
    bankPays($tere); // pagó tarde: sin lugar

    $report = test()->getJson("/api/pools/{$pool['id']}/report", admin())->assertOk()->json();
    expect($report['balanced'])->toBeTrue()
        ->and($report['totals'])->toMatchArray(['collectedCents' => 70000, 'refundPendingCents' => 35000, 'keptCents' => 35000, 'chargesCount' => 2])
        ->and($report['checks'][0]['label'])->toContain('Cuadra: $700.00 MXN en 2 cargos')
        ->and($report['checks'][1])->toMatchArray(['ok' => false]);

    $tereSlot = slotNamed($pool['id'], 'Tere');
    test()->postJson("/api/pools/{$pool['id']}/slots/{$tereSlot['id']}/refund", [], admin())->assertOk();
    test()->postJson("/api/pools/{$pool['id']}/slots/{$tereSlot['id']}/refund", [], admin())->assertStatus(422);

    $after = test()->getJson("/api/pools/{$pool['id']}/report", admin())->json();
    expect($after['totals'])->toMatchArray(['refundPendingCents' => 0, 'refundSettledCents' => 35000])
        ->and($after['checks'][1])->toBe(['ok' => true, 'label' => 'Sin devoluciones pendientes'])
        ->and(slotNamed($pool['id'], 'Tere')['refundedAt'])->not->toBeNull()
        ->and(DB::table('pool_events')->where('type', 'RefundSettled')->count())->toBe(1);
});

it('el CSV del cierre abre en Excel y no permite fórmulas inyectadas', function () {
    $pool = openPool('split', ['people' => [['name' => '=HYPERLINK("x")'], ['name' => 'Beto']]]);
    payAndSettle($pool['id'], ['slotId' => $pool['slots'][1]['id']]);

    $response = test()->get("/api/pools/{$pool['id']}/report.csv", admin())->assertOk();
    $csv = $response->getContent();

    expect($response->headers->get('Content-Type'))->toContain('text/csv')
        ->and($response->headers->get('Content-Disposition'))->toContain('cierre-cena-de-lalo.csv')
        ->and(str_starts_with((string) $csv, "\xEF\xBB\xBF"))->toBeTrue()
        ->and($csv)->toContain("\"'=HYPERLINK(\"\"x\"\")\"")
        ->and($csv)->toContain('Beto,,')
        ->and($csv)->toContain('450.00')
        ->and($csv)->toContain('✓ Cuadra');
});

it('el reporte detecta si el libro y los cupos no cuadran', function () {
    $pool = openPool('split');
    payAndSettle($pool['id'], ['slotId' => $pool['slots'][0]['id']]);
    DB::table('slots')->where('id', $pool['slots'][0]['id'])->update(['paid_cents' => 1]);

    $report = test()->getJson("/api/pools/{$pool['id']}/report", admin())->json();

    expect($report['balanced'])->toBeFalse()->and($report['checks'][0]['label'])->toStartWith('No cuadra');
});
