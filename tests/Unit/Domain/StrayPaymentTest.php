<?php

use App\Domain\DomainError;
use App\Domain\Money;
use App\Domain\PaymentChannel;
use App\Domain\StrayPayment;
use App\Domain\StrayStatus;

function stray(?string $numRef = '1234', ?string $concept = '  pago   fact F-102 '): StrayPayment
{
    $now = new DateTimeImmutable('2026-12-12 20:00:00 UTC');

    return StrayPayment::arrived('tx1', Money::fromPesos(950), PaymentChannel::CodiQr, $now, $numRef, $concept, 'SIM1', 'sin cobro', $now);
}

it('normaliza referencia y concepto; 0 es «sin referencia»', function () {
    expect(stray()->numRef)->toBe('0001234')
        ->and(stray()->concept)->toBe('pago fact F-102')
        ->and(stray('0')->numRef)->toBeNull()
        ->and(stray('abc')->numRef)->toBeNull()
        ->and(stray(concept: '   ')->concept)->toBeNull();
});

it('se asigna o se descarta una sola vez', function () {
    $now = new DateTimeImmutable('2026-12-12 21:00:00 UTC');
    $p = stray();
    $p->assign('pool', 'slot', 'a mano', $now);

    expect($p->status())->toBe(StrayStatus::Assigned)
        ->and($p->resolution())->toBe('a mano')
        ->and(fn () => $p->dismiss('no es nuestro', $now))->toThrow(DomainError::class, 'ya se resolvió');
});

it('descartar exige una nota de qué pasó', function () {
    $now = new DateTimeImmutable('2026-12-12 21:00:00 UTC');

    expect(fn () => stray()->dismiss('ok', $now))->toThrow(DomainError::class, 'Escribe qué pasó');

    $p = stray();
    $p->dismiss('Era de otro negocio; lo devolví por SPEI', $now);
    expect($p->status())->toBe(StrayStatus::Dismissed);
});
