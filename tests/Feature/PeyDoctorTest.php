<?php

use App\Application\Errors\PaymentProviderError;
use App\Application\Ports\PaymentGateway;
use App\Infrastructure\Pey\PeyAccountProbe;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/* Diagnóstico de la cuenta de Pey (ADR 0013): solo lectura, sin secretos. */

function probe(): PeyAccountProbe
{
    return new PeyAccountProbe(app(Factory::class), 'https://api.pey.mx', 'pk_live_x', 5);
}

function liveWithoutPaymentAccounts(): void
{
    config(['cuadra.pey.mode' => 'live', 'cuadra.pey.api_key' => 'pk_live_secreta', 'cuadra.pey.webhook_secret' => 'whsec_'.base64_encode('s'), 'cuadra.pey.codi' => 'off']);
    Http::fake([
        'api.pey.mx/transaction/*' => Http::response(['error' => ['message' => 'not found']], 404),
        'api.pey.mx/payment-link/create' => Http::response(['error' => ['message' => 'API key has no payment methods enabled']], 403),
    ]);
}

it('la key sirve si Pey responde 404 a una transacción inexistente; no si responde 401', function () {
    Http::fake(['api.pey.mx/transaction/*' => Http::sequence()->push([], 404)->push([], 401)->pushFailedConnection()]);

    expect(probe()->keyAccepted())->toBeTrue()
        ->and(probe()->keyAccepted())->toBeFalse()
        ->and(probe()->keyAccepted())->toBeNull();
    Http::assertSent(fn (Request $r) => $r->method() === 'GET');
});

it('lee el estado CoDi de la cuenta bancaria y nunca escribe', function () {
    Http::fake(['api.pey.mx/bank-account/ba_1' => Http::response(['id' => 'ba_1', 'codiStatus' => 'PROCESSING', 'errorMessage' => null])]);

    expect(probe()->bankAccount('ba_1'))->toBe(['codiStatus' => 'PROCESSING', 'errorMessage' => null]);
    Http::assertNotSent(fn (Request $r) => $r->method() !== 'GET');
});

it('«Missing bankAccountId or stripeAccountId» también es una key sin cuenta de pago', function () {
    expect((new PaymentProviderError('Missing bankAccountId or stripeAccountId in auth information', 400))->kind())
        ->toBe(PaymentProviderError::PAYMENTS_NOT_ENABLED);
});

it('tras un intento con tarjeta rechazado, el organizador ve qué hacer en Pey', function () {
    liveWithoutPaymentAccounts();
    $pool = openPool('gift');

    payFor($pool['id'], ['name' => 'Lu', 'amount' => 10, 'channel' => 'link'])
        ->assertStatus(424)->assertJson(['type' => 'PAYMENTS_NOT_ENABLED']);
    // Una consulta que Pey acepta después no borra el diagnóstico: la tarjeta se juzga por sus cobros.
    expect(app(PaymentGateway::class)->getTransaction('cualquiera'))->toBeNull();

    $health = $this->getJson('/api/operator/health', admin())->assertOk()->json();
    expect($health['diagnosis'])->toMatchArray(['status' => 'no_payment_accounts', 'card' => false, 'codi' => false])
        ->and(json_encode($health))->not->toContain('pk_live_secreta');
});

it('cuadra:pey-doctor explica los pasos y falla mientras no se pueda cobrar', function () {
    liveWithoutPaymentAccounts();
    $pool = openPool('gift');
    payFor($pool['id'], ['name' => 'Lu', 'amount' => 10, 'channel' => 'link'])->assertStatus(424);

    $this->artisan('cuadra:pey-doctor')
        ->expectsOutputToContain('no tiene una cuenta de pago vinculada')
        ->expectsOutputToContain('Tarjeta: no')
        ->expectsOutputToContain('portal.pey.mx → Finanzas')
        ->doesntExpectOutputToContain('pk_live_secreta')
        ->assertFailed();
});

it('en simulador el diagnóstico no llama a Pey', function () {
    Http::fake();

    $this->artisan('cuadra:pey-doctor')->expectsOutputToContain('Modo simulador')->assertSuccessful();
    Http::assertNothingSent();
});
