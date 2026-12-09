<?php

use App\Application\Errors\PaymentProviderError;
use App\Application\Ports\CodiCharge;
use App\Application\Ports\PaymentGateway;
use App\Domain\Money;
use App\Infrastructure\Pey\PeyHttpGateway;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function gateway(): PeyHttpGateway
{
    return new PeyHttpGateway(app(Factory::class), 'https://api.pey.mx', 'pey_test_key', 5);
}

function charge(): CodiCharge
{
    return new CodiCharge(Money::cents(550), 'Cuadra Cena #1234567', '1234567', 900, ['paymentRequestId' => 'pr1']);
}

it('crea un QR CoDi con el contrato de Pey (montos en pesos, Bearer)', function () {
    Http::fake(['api.pey.mx/codi/qr' => Http::response(['id' => 'qr1', 'qrString' => '{"TYP":20}'])]);

    expect(gateway()->createQr(charge()))->toBe(['codiQrId' => 'qr1', 'qrString' => '{"TYP":20}']);

    Http::assertSent(fn (Request $r) => $r->url() === 'https://api.pey.mx/codi/qr'
        && $r->hasHeader('Authorization', 'Bearer pey_test_key')
        && $r['amount'] === 5.5
        && $r['expiration'] === 900
        && $r['metadata'] === ['paymentRequestId' => 'pr1']);
});

it('envía la notificación de cobro al celular', function () {
    Http::fake(['api.pey.mx/codi/pn' => Http::response(['transactionId' => 'TX1', 'codiId' => '123'])]);

    expect(gateway()->sendPushNotification(charge(), '5512345678'))->toBe(['transactionId' => 'TX1', 'codiId' => '123']);
    Http::assertSent(fn (Request $r) => $r['phoneNumber'] === '5512345678');
});

it('confirma una transacción usando el monto base (sin comisión)', function () {
    Http::fake(['api.pey.mx/transaction/TX1' => Http::response([
        'id' => 'TX1', 'status' => 'PAID', 'amount' => 5.62, 'datePaid' => 1765569600,
        'amountBreakdown' => ['base' => 5.5, 'fee' => 0.12],
        'metadata' => ['externalMetadata' => ['paymentRequestId' => 'pr1']],
    ])]);

    $tx = gateway()->getTransaction('TX1');

    expect($tx?->paid)->toBeTrue()
        ->and($tx?->amount->cents)->toBe(550)
        ->and($tx?->externalMetadata)->toBe(['paymentRequestId' => 'pr1']);
});

it('una transacción desconocida es null (404)', function () {
    Http::fake(['api.pey.mx/*' => Http::response(['error' => ['message' => 'no', 'type' => 'not_found']], 404)]);

    expect(gateway()->getTransaction('X'))->toBeNull()
        ->and(gateway()->listQrTransactions('Y'))->toBe([]);
});

it('lista los pagos de un QR', function () {
    Http::fake(['api.pey.mx/transaction/codi/qr/qr1' => Http::response(['items' => [
        ['id' => 'A', 'status' => 'PAID', 'amount' => 5],
        ['id' => 'B', 'status' => 'PENDING', 'amount' => 5],
    ]])]);

    expect(array_map(fn ($t) => [$t->id, $t->paid], gateway()->listQrTransactions('qr1')))->toBe([['A', true], ['B', false]]);
});

it('traduce los errores de Pey', function () {
    Http::fake(['api.pey.mx/*' => Http::response(['error' => ['message' => 'Monto inválido', 'type' => 'invalid_request']], 400)]);

    try {
        gateway()->createQr(charge());
        $this->fail('Debió fallar');
    } catch (PaymentProviderError $e) {
        expect($e->getMessage())->toBe('Monto inválido')->and($e->status)->toBe(400)->and($e->type)->toBe('invalid_request');
    }
});

it('reintenta las consultas ante fallas de red', function () {
    Http::fake(['api.pey.mx/transaction/TX1' => Http::sequence()
        ->pushFailedConnection()
        ->push(['id' => 'TX1', 'status' => 'PAID', 'amount' => 5])]);

    expect(gateway()->getTransaction('TX1')?->paid)->toBeTrue();
});

it('nunca reintenta la creación de un cobro (no es idempotente en Pey)', function () {
    Http::fake(['api.pey.mx/codi/qr' => Http::sequence()
        ->pushFailedConnection()
        ->push(['id' => 'qr-duplicado', 'qrString' => 'x'])]);

    expect(fn () => gateway()->createQr(charge()))->toThrow(PaymentProviderError::class, 'Pey no respondió');
});

it('traduce las fallas de Pey a respuestas que la pantalla puede explicar', function (PaymentProviderError $error, int $status, string $type) {
    $this->mock(PaymentGateway::class)->shouldReceive('createQr')->andThrow($error);
    $pool = openPool('workshop', ['seats' => 1]);

    payFor($pool['id'], ['name' => 'Tere'])->assertStatus($status)->assertJson(['type' => $type]);
    // El cobro nunca existió: el lugar apartado se suelta en ese momento.
    expect(poolView($pool['id'])['totals']['seatsAvailable'])->toBe(1);
})->with([
    'CoDi sin activar' => [fn () => new PaymentProviderError('API key does not have CoDi enabled', 403), 424, 'CODI_NOT_ENABLED'],
    'cuenta sin métodos de pago' => [fn () => new PaymentProviderError('API key has no payment methods enabled', 403), 424, 'PAYMENTS_NOT_ENABLED'],
    'rechazo' => [fn () => new PaymentProviderError('Invalid phone', 400), 424, 'PROVIDER_REJECTED'],
    'Pey caído' => [fn () => new PaymentProviderError('Pey respondió 500', 500), 503, 'PROVIDER_UNAVAILABLE'],
    'sin red' => [fn () => new PaymentProviderError('timeout'), 503, 'PROVIDER_UNAVAILABLE'],
]);

it('el estado de Pey queda anotado para el organizador, sin secretos', function () {
    Http::fake(['api.pey.mx/*' => Http::response(['error' => ['message' => 'API key does not have CoDi enabled']], 403)]);
    config(['cuadra.pey.mode' => 'live', 'cuadra.pey.api_key' => 'pk_live_secreta', 'cuadra.pey.webhook_secret' => 'whsec_x']);
    $pool = openPool('gift');

    payFor($pool['id'], ['name' => 'Lu', 'amount' => 100])->assertStatus(424);

    $health = $this->getJson('/api/operator/health', admin())->assertOk()->json();
    expect($health['mode'])->toBe('live')
        ->and($health['pey'])->toMatchArray(['ok' => false, 'kind' => 'codi_not_enabled'])
        ->and(json_encode($health))->not->toContain('pk_live_secreta');
});
