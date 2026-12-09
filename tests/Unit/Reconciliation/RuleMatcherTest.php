<?php

use App\Application\Reconciliation\RuleMatcher;
use App\Application\Reconciliation\SlotCandidate;
use App\Domain\Money;
use App\Domain\PaymentChannel;
use App\Domain\PoolKind;
use App\Domain\StrayPayment;

function invoice(string $slotId, string $folio, ?string $customer, float $remaining, string $reference = '1000001'): SlotCandidate
{
    return new SlotCandidate('p1', 'Cobranza', PoolKind::Invoices, $slotId, $folio, $customer, $reference, Money::fromPesos($remaining), Money::fromPesos($remaining));
}

function paid(float $amount, ?string $concept = null, ?string $numRef = null): StrayPayment
{
    $now = new DateTimeImmutable('2026-12-12 20:00:00 UTC');

    return StrayPayment::arrived('tx', Money::fromPesos($amount), PaymentChannel::CodiQr, $now, $numRef, $concept, null, 'sin cobro', $now);
}

$candidates = fn () => [
    invoice('a', 'F-101', 'Papelería Luna', 1800, '1111111'),
    invoice('b', 'F-102', 'Café Raíz', 950, '2222222'),
    invoice('c', 'F-1020', 'Ferretería López', 950, '3333333'),
];

it('el folio en el concepto gana, aunque venga sin guion o con espacios', function () use ($candidates) {
    foreach (['pago fact F102', 'F 102 cafe', 'abono f-102'] as $concept) {
        $top = (new RuleMatcher)->rank(paid(950, $concept), $candidates())[0];
        expect($top->candidate->slotId)->toBe('b')->and($top->reasons[0])->toContain('folio F-102');
    }
});

it('F-1020 no se confunde con F-102', function () use ($candidates) {
    $top = (new RuleMatcher)->rank(paid(950, 'factura F1020'), $candidates())[0];

    expect($top->candidate->slotId)->toBe('c');
});

it('el nombre del cliente sin acentos y el monto exacto también cuentan', function () use ($candidates) {
    $ranked = (new RuleMatcher)->rank(paid(1800, 'PAPELERIA LUNA SA DE CV'), $candidates());

    expect($ranked[0]->candidate->slotId)->toBe('a')
        ->and($ranked[0]->confidence())->toBe('media')
        ->and(implode(' ', $ranked[0]->reasons))->toContain('Papelería Luna')->toContain('justo lo que falta');
});

it('solo el monto: sugerencias de baja confianza, la más cercana primero', function () use ($candidates) {
    $ranked = (new RuleMatcher)->rank(paid(950), $candidates());

    expect(array_map(fn ($s) => $s->candidate->slotId, $ranked))->toBe(['b', 'c'])
        ->and($ranked[0]->confidence())->toBe('baja');
});

it('nada creíble → sin sugerencias', function () use ($candidates) {
    expect((new RuleMatcher)->rank(paid(77, 'regalo de cumpleaños'), $candidates()))->toBe([]);
});

it('aplica solo por referencia única y sin exceder lo que falta', function () use ($candidates) {
    $rules = new RuleMatcher;

    expect($rules->certainByReference(paid(950, null, '2222222'), $candidates())?->slotId)->toBe('b')
        ->and($rules->certainByReference(paid(500, null, '2222222'), $candidates())?->slotId)->toBe('b')
        ->and($rules->certainByReference(paid(951, null, '2222222'), $candidates()))->toBeNull()
        ->and($rules->certainByReference(paid(950), $candidates()))->toBeNull()
        ->and($rules->certainByReference(paid(950, null, '2222222'), [...$candidates(), invoice('d', 'X', null, 950, '2222222')]))->toBeNull();
});
