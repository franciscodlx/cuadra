<?php

use App\Domain\DomainError;
use App\Domain\Money;

it('convierte pesos a centavos sin errores de punto flotante', function () {
    expect(Money::fromPesos(0.1)->plus(Money::fromPesos(0.2))->cents)->toBe(30)
        ->and(Money::fromPesos('1234.56')->cents)->toBe(123456)
        ->and(Money::cents(123456)->format())->toBe('$1,234.56 MXN');
});

it('reparte sin perder ni inventar un centavo', function (int $total, int $parts, array $expected) {
    $shares = Money::cents($total)->allocate($parts);

    expect(array_map(fn (Money $m) => $m->cents, $shares))->toBe($expected)
        ->and(Money::sum($shares)->cents)->toBe($total);
})->with([
    'exacto' => [900, 3, [300, 300, 300]],
    'sobra un centavo' => [1000, 3, [334, 333, 333]],
    'sobran dos' => [101, 3, [34, 34, 33]],
    'menos centavos que partes' => [2, 3, [1, 1, 0]],
]);

it('lo que falta nunca es negativo', function () {
    expect(Money::cents(100)->minusOrZero(Money::cents(250))->cents)->toBe(0)
        ->and(Money::cents(250)->minusOrZero(Money::cents(100))->cents)->toBe(150);
});

it('rechaza montos negativos o inválidos', function () {
    expect(fn () => Money::cents(-1))->toThrow(DomainError::class)
        ->and(fn () => Money::fromPesos('abc'))->toThrow(DomainError::class)
        ->and(fn () => Money::cents(10)->allocate(0))->toThrow(DomainError::class);
});
