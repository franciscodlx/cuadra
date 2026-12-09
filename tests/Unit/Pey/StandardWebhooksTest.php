<?php

use App\Application\Errors\InvalidSignature;
use App\Infrastructure\Pey\StandardWebhooks;

// Vector del estándar (https://github.com/standard-webhooks/standard-webhooks, specifications).
const SPEC_SECRET = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';
const SPEC_ID = 'msg_p5jXN8AQM9LWM0D4loKWxJek';
const SPEC_TS = 1614265330;
const SPEC_BODY = '{"test": 2432232314}';
const SPEC_SIGNATURE = 'v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE=';

function headers(string $signature = SPEC_SIGNATURE, int $ts = SPEC_TS, string $id = SPEC_ID): array
{
    return ['webhook-id' => $id, 'webhook-timestamp' => (string) $ts, 'webhook-signature' => $signature];
}

$now = (new DateTimeImmutable)->setTimestamp(SPEC_TS + 10);

it('firma igual que el vector oficial del estándar', function () {
    expect((new StandardWebhooks(SPEC_SECRET))->sign(SPEC_ID, SPEC_TS, SPEC_BODY))->toBe(SPEC_SIGNATURE);
});

it('verifica y devuelve el webhook-id', function () use ($now) {
    expect((new StandardWebhooks(SPEC_SECRET))->verify(SPEC_BODY, headers(), $now))->toBe(SPEC_ID);
});

it('acepta varias firmas (rotación de secretos)', function () use ($now) {
    expect((new StandardWebhooks(SPEC_SECRET))->verify(SPEC_BODY, headers('v1,Zm9v '.SPEC_SIGNATURE), $now))->toBe(SPEC_ID);
});

it('rechaza lo que no está bien firmado', function (string $body, array $headers) use ($now) {
    expect(fn () => (new StandardWebhooks(SPEC_SECRET))->verify($body, $headers, $now))->toThrow(InvalidSignature::class);
})->with([
    'cuerpo alterado' => [SPEC_BODY.' ', headers()],
    'firma de otra versión' => [SPEC_BODY, headers('v2,'.substr(SPEC_SIGNATURE, 3))],
    'sin encabezados' => [SPEC_BODY, []],
    'timestamp no numérico' => [SPEC_BODY, ['webhook-id' => SPEC_ID, 'webhook-timestamp' => 'abc', 'webhook-signature' => SPEC_SIGNATURE]],
    'otro id' => [SPEC_BODY, headers(id: 'msg_otro')],
]);

it('rechaza mensajes fuera de la ventana de 5 minutos (repetición)', function () {
    $late = (new DateTimeImmutable)->setTimestamp(SPEC_TS + 301);
    (new StandardWebhooks(SPEC_SECRET))->verify(SPEC_BODY, headers(), $late);
})->throws(InvalidSignature::class, 'ventana');

it('no acepta un secreto vacío', function () {
    new StandardWebhooks('whsec_');
})->throws(InvalidArgumentException::class);
