<?php

use App\Infrastructure\Agent\RequestParser;

it('reconoce el caso por sus palabras', function (string $text, ?string $kind) {
    expect(RequestParser::intent($text))->toBe($kind);
})->with([
    ['Cena de $900 entre Ana y Luis', 'split'],
    ['Regalo para Mariana', 'gift'],
    ['Taller de cerámica con 10 lugares', 'workshop'],
    ['Cobra la factura F-1', 'invoices'],
    ['Comidas patrocinadas a $65', 'meals'],
    ['¿Cuánto falta en la cena?', 'status'],
    ['hola', null],
]);

it('lee montos con signo, comas, centavos o «pesos»', function () {
    expect(RequestParser::amounts('$1,250.50 y luego 300 pesos y $9'))->toBe([1250.5, 300.0, 9.0])
        ->and(RequestParser::amount('una cena de 1200 entre 3'))->toBe(1200.0)
        ->and(RequestParser::amount('somos 4 personas'))->toBeNull();
});

it('saca nombres después de «entre»', function () {
    expect(RequestParser::people('Cena de $900 entre ana, Luis y Sofi con 10% de propina'))->toBe(['Ana', 'Luis', 'Sofi'])
        ->and(RequestParser::people('pizza entre 3 personas'))->toBe(['Persona 1', 'Persona 2', 'Persona 3'])
        ->and(RequestParser::people('cena de $900'))->toBe([]);
});

it('lee facturas renglón por renglón', function () {
    expect(RequestParser::invoices("F-101 Papelería Luna $1,800\nF-102, Café Raíz, 950\nsin folio $10"))->toBe([
        ['folio' => 'F-101', 'customer' => 'Papelería Luna', 'amount' => 1800.0],
        ['folio' => 'F-102', 'customer' => 'Café Raíz', 'amount' => 950.0],
    ]);
});

it('propone un título corto', function (string $text, string $kind, string $title) {
    expect(RequestParser::title($text, $kind))->toBe($title);
})->with([
    ['«Posada 2026» de $5,000 entre todos', 'split', 'Posada 2026'],
    ['cena del viernes de $1,200 entre Ana y Luis', 'split', 'Cena del viernes'],
    ['Taller de cerámica, 12 lugares', 'workshop', 'Taller de cerámica'],
    ['juntemos para Mariana $3,000', 'gift', 'Regalo para Mariana'],
    ['$65 cada una', 'meals', 'Comidas patrocinadas'],
]);
