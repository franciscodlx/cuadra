<?php

use App\Application\Errors\PaymentProviderError;
use App\Infrastructure\Pey\CodiSwitch;
use App\Infrastructure\System\CacheServiceHealth;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Tests\Support\FixedClock;

function codiSwitch(string $mode, ?CacheServiceHealth $health = null, ?FixedClock $clock = null): CodiSwitch
{
    $clock ??= new FixedClock;

    return new CodiSwitch($mode, $health ?? new CacheServiceHealth(new Repository(new ArrayStore), $clock), $clock, 600);
}

it('on y off mandan sobre lo observado', function () {
    $clock = new FixedClock;
    $health = new CacheServiceHealth(new Repository(new ArrayStore), $clock);
    $health->failed(CodiSwitch::SERVICE, PaymentProviderError::CODI_NOT_ENABLED, 'no');

    expect(codiSwitch('on', $health, $clock)->available())->toBeTrue()
        ->and(codiSwitch('off', $health, $clock)->available())->toBeFalse()
        ->and(codiSwitch('off')->mode())->toBe('off');
});

it('auto ofrece CoDi hasta que Pey dice que la cuenta no lo tiene', function () {
    $clock = new FixedClock;
    $health = new CacheServiceHealth(new Repository(new ArrayStore), $clock);
    $codi = codiSwitch('auto', $health, $clock);

    expect($codi->available())->toBeTrue();

    $health->failed(CodiSwitch::SERVICE, PaymentProviderError::CODI_NOT_ENABLED, 'API key does not have CoDi enabled');
    expect($codi->available())->toBeFalse();

    // Pasado el plazo se vuelve a intentar: en cuanto Pey lo activa, se nota con el siguiente cobro.
    $clock->advance(600);
    expect($codi->available())->toBeTrue();
});

it('auto no apaga CoDi por otras fallas ni tras un cobro CoDi exitoso', function () {
    $clock = new FixedClock;
    $health = new CacheServiceHealth(new Repository(new ArrayStore), $clock);
    $codi = codiSwitch('auto', $health, $clock);

    $health->failed(CodiSwitch::SERVICE, PaymentProviderError::UNAVAILABLE, 'Pey respondió 500');
    expect($codi->available())->toBeTrue();

    $health->failed(CodiSwitch::SERVICE, PaymentProviderError::CODI_NOT_ENABLED, 'no');
    $health->ok(CodiSwitch::SERVICE);
    expect($codi->available())->toBeTrue();
});

it('un valor desconocido se trata como auto', function () {
    expect(codiSwitch('quizas')->mode())->toBe('auto')
        ->and(codiSwitch('quizas')->available())->toBeTrue();
});
