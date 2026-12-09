<?php

use App\Application\Agent\SplitCalculator;
use App\Domain\Money;

$cents = fn (array $r): array => array_map(fn (array $s) => $s['amount']->cents, $r['shares']);

it('reparte en partes iguales y los centavos sobrantes van a las primeras', function () use ($cents) {
    $r = SplitCalculator::split(Money::cents(1000), ['Ana', 'Beto', 'Caro']);

    expect($cents($r))->toBe([334, 333, 333])->and($r['total']->cents)->toBe(1000)->and($r['tip']->cents)->toBe(0);
});

it('suma la propina proporcional y cuadra al centavo', function () use ($cents) {
    $r = SplitCalculator::split(Money::fromPesos(850), ['Marco', 'Paty', 'Juan'], 10);

    expect($r['total']->cents)->toBe(93500)
        ->and(array_sum($cents($r)))->toBe(93500)
        ->and($cents($r))->toBe([31168, 31166, 31166]);
});

it('respeta partes fijas y reparte el resto entre los demás', function () use ($cents) {
    $r = SplitCalculator::split(Money::fromPesos(1000), ['Ana', 'Beto', 'Caro'], 0, ['Ana' => Money::fromPesos(200)]);

    expect($cents($r))->toBe([20000, 40000, 40000]);
});

it('la propina también le toca a quien tiene parte fija, en proporción', function () use ($cents) {
    $r = SplitCalculator::split(Money::fromPesos(1000), ['Ana', 'Beto'], 10, ['Ana' => Money::fromPesos(200)]);

    expect($cents($r))->toBe([22000, 88000])->and(array_sum($cents($r)))->toBe(110000);
});

it('rechaza repartos imposibles', function (array $names, float $tip, array $fixed) {
    SplitCalculator::split(Money::fromPesos(100), $names, $tip, $fixed);
})->throws(InvalidArgumentException::class)->with([
    'una sola persona' => [['Ana'], 0, []],
    'propina absurda' => [['Ana', 'Beto'], 80, []],
    'fijas mayores al total' => [['Ana', 'Beto'], 0, ['Ana' => Money::fromPesos(150)]],
    'todas fijas que no suman' => [['Ana', 'Beto'], 0, ['Ana' => Money::fromPesos(30), 'Beto' => Money::fromPesos(30)]],
]);
