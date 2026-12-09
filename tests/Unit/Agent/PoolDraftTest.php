<?php

use App\Application\Agent\PoolDraft;
use App\Domain\PoolKind;

it('normaliza montos como «$1,250.50» y arma el comando', function () {
    $draft = PoolDraft::check(['kind' => 'split', 'title' => '  Cena  ', 'total' => '$1,250.50', 'people' => [['name' => 'Ana'], 'Beto']]);

    expect($draft->isValid())->toBeTrue()
        ->and($draft->command->kind)->toBe(PoolKind::Split)
        ->and($draft->command->total->cents)->toBe(125050)
        ->and($draft->proposal)->toBe(['kind' => 'split', 'title' => 'Cena', 'total' => 1250.5, 'people' => [['name' => 'Ana'], ['name' => 'Beto']]]);
});

it('explica cada campo que falta o sobra, para que el modelo se corrija', function () {
    $draft = PoolDraft::check(['kind' => 'workshop', 'title' => '', 'seats' => 500, 'price' => 'gratis']);

    expect($draft->isValid())->toBeFalse()
        ->and($draft->errors)->toBe([
            'title es obligatorio, de 1 a 80 caracteres',
            'seats debe ser un entero entre 1 y 200',
            'price debe ser un monto en pesos entre 1 y 100000',
        ]);
});

it('rechaza tipos que no existen', function () {
    expect(PoolDraft::check(['kind' => 'loan', 'title' => 'x'])->errors)->toBe(['kind debe ser split, gift, workshop, invoices o meals']);
});

it('valida cada factura', function () {
    $draft = PoolDraft::check(['kind' => 'invoices', 'title' => 'Cobranza', 'invoices' => [
        ['folio' => 'F-1', 'customer' => 'Luna', 'amount' => 100],
        ['folio' => '', 'amount' => 50],
    ]]);

    expect($draft->errors)->toBe(['invoices[1].folio es obligatorio, hasta 60 caracteres']);
});

it('ignora campos que no son del tipo de bolsa', function () {
    $draft = PoolDraft::check(['kind' => 'gift', 'title' => 'Regalo', 'goal' => 3000, 'seats' => 4, 'people' => ['Ana']]);

    expect($draft->proposal)->toBe(['kind' => 'gift', 'title' => 'Regalo', 'goal' => 3000.0]);
});
