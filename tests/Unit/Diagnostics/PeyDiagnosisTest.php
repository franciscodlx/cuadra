<?php

use App\Application\Diagnostics\PeyDiagnosis;

$ok = ['ok' => true, 'kind' => null, 'message' => null, 'at' => '2026-12-09T19:00:00+00:00'];
$fail = fn (string $kind) => ['ok' => false, 'kind' => $kind, 'message' => 'x', 'at' => '2026-12-09T19:00:00+00:00'];

it('en simulador no hay nada que hacer en Pey', function () {
    expect(PeyDiagnosis::from(false, null, null, null, null, null, false)->status)->toBe(PeyDiagnosis::SIMULATOR);
});

it('una key rechazada manda sobre todo lo demás', function () use ($ok) {
    $d = PeyDiagnosis::from(true, false, $ok, $ok, $ok, null, false);

    expect($d->status)->toBe(PeyDiagnosis::KEY_REJECTED)
        ->and($d->card)->toBeFalse();
});

it('sin cuenta de pago vinculada explica Finanzas y Desarrollador', function () use ($fail) {
    $d = PeyDiagnosis::from(true, true, $fail('payments_not_enabled'), null, null, null, true);

    expect($d->status)->toBe(PeyDiagnosis::NO_PAYMENT_ACCOUNTS)
        ->and($d->card)->toBeFalse()
        ->and($d->codi)->toBeFalse()
        ->and(implode(' ', $d->steps))->toContain('Finanzas')->toContain('Desarrollador')->toContain('stripe');
});

it('reconoce el rechazo guardado antes de anotar la tarjeta aparte', function () use ($fail) {
    expect(PeyDiagnosis::from(true, true, null, null, $fail('payments_not_enabled'), null, true)->status)
        ->toBe(PeyDiagnosis::NO_PAYMENT_ACCOUNTS);
});

it('tarjeta que cobra y CoDi apagado a propósito: todo bien', function () use ($ok) {
    $d = PeyDiagnosis::from(true, true, $ok, null, $ok, null, true);

    expect($d->status)->toBe(PeyDiagnosis::OK)
        ->and($d->card)->toBeTrue()
        ->and($d->codi)->toBeFalse();
});

it('CoDi en registro ante Banxico: pendiente, con el estado de la cuenta', function () use ($ok) {
    $d = PeyDiagnosis::from(true, true, $ok, null, $ok, ['codiStatus' => 'PROCESSING', 'errorMessage' => null], false);

    expect($d->status)->toBe(PeyDiagnosis::CODI_PENDING)
        ->and($d->steps[0])->toContain('PROCESSING');
});

it('CoDi rechazado por la cuenta sin estado bancario: pendiente', function () use ($ok, $fail) {
    expect(PeyDiagnosis::from(true, true, $ok, $fail('codi_not_enabled'), $ok, null, false)->status)
        ->toBe(PeyDiagnosis::CODI_PENDING);
});

it('Banxico rechazó la cuenta: muestra el motivo de Pey', function () use ($ok) {
    $d = PeyDiagnosis::from(true, true, $ok, null, $ok, ['codiStatus' => 'ERROR', 'errorMessage' => 'CLABE inválida'], false);

    expect($d->status)->toBe(PeyDiagnosis::CODI_ERROR)
        ->and($d->steps[0])->toContain('CLABE inválida');
});

it('CoDi activo en el banco cuenta aunque nadie haya cobrado aún', function () {
    $d = PeyDiagnosis::from(true, true, null, null, null, ['codiStatus' => 'ACTIVE', 'errorMessage' => null], false);

    expect($d->status)->toBe(PeyDiagnosis::OK)
        ->and($d->codi)->toBeTrue();
});

it('sin cobros todavía: pide uno de prueba', function () use ($ok) {
    expect(PeyDiagnosis::from(true, true, null, null, $ok, null, false)->status)->toBe(PeyDiagnosis::UNTESTED);
});

it('Pey caído y sin respuesta a la key: momentáneo', function () use ($fail) {
    expect(PeyDiagnosis::from(true, null, null, null, $fail('unavailable'), null, false)->status)->toBe(PeyDiagnosis::UNREACHABLE);
});
