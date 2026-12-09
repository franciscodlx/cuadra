<?php

use App\Application\Reconciliation\InvoiceCsv;

it('lee encabezados en español en cualquier orden, con BOM y comillas', function () {
    $csv = "\xEF\xBB\xBFCliente,Importe,Folio\n\"Papelería Luna, SA\",\"$1,800.00\",F-101\nCafé Raíz,950,F-102\n";
    $out = InvoiceCsv::parse($csv);

    expect($out['header'])->toBeTrue()
        ->and($out['errors'])->toBe([])
        ->and($out['rows'])->toBe([
            ['folio' => 'F-101', 'customer' => 'Papelería Luna, SA', 'amount' => 1800.0],
            ['folio' => 'F-102', 'customer' => 'Café Raíz', 'amount' => 950.0],
        ]);
});

it('Excel en español: punto y coma, montos 1.250,50 y Windows-1252', function () {
    $csv = mb_convert_encoding("Folio;Razón social;Total\nA-1;Panadería Ñandú;1.250,50\nA-2;Tortillería;980,5\n", 'Windows-1252', 'UTF-8');
    $out = InvoiceCsv::parse($csv);

    expect($out['delimiter'])->toBe(';')
        ->and($out['rows'][0])->toBe(['folio' => 'A-1', 'customer' => 'Panadería Ñandú', 'amount' => 1250.5])
        ->and($out['rows'][1]['amount'])->toBe(980.5);
});

it('sin encabezado: folio, cliente, monto (o folio, monto)', function () {
    expect(InvoiceCsv::parse("F-1,Luna,100\nF-2,Raíz,200")['rows'][1])->toBe(['folio' => 'F-2', 'customer' => 'Raíz', 'amount' => 200.0])
        ->and(InvoiceCsv::parse("F-1\t100\nF-2\t200")['rows'][0])->toBe(['folio' => 'F-1', 'customer' => null, 'amount' => 100.0]);
});

it('reporta errores por renglón sin perder los buenos', function () {
    $out = InvoiceCsv::parse("Folio,Cliente,Monto\nF-1,Luna,100\n,Sin folio,50\nF-2,Raíz,mucho\nF-1,Otra vez,30\nF-3,Cero,0\nF-4,Bien,40");

    expect(array_column($out['rows'], 'folio'))->toBe(['F-1', 'F-4'])
        ->and($out['errors'])->toBe([
            ['line' => 3, 'message' => 'Falta el folio'],
            ['line' => 4, 'message' => 'No entendimos el monto «mucho»'],
            ['line' => 5, 'message' => 'El folio F-1 está repetido en el archivo (renglón 2)'],
            ['line' => 6, 'message' => 'El monto debe estar entre $1 y $1,000,000'],
        ]);
});

it('corta en 200 facturas y en 200 KB', function () {
    $many = implode("\n", array_map(fn ($i) => "F-{$i},C,10", range(1, 205)));
    $out = InvoiceCsv::parse($many);

    expect($out['rows'])->toHaveCount(200)
        ->and($out['errors'][0]['message'])->toContain('Caben 200')
        ->and(InvoiceCsv::parse(str_repeat('x', 200_001))['errors'][0]['message'])->toContain('200 KB');
});
