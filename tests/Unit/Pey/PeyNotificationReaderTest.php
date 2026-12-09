<?php

use App\Application\Errors\InvalidSignature;
use App\Application\Errors\MalformedNotification;
use App\Domain\PaymentChannel;
use App\Infrastructure\Pey\PeyNotificationReader;
use App\Infrastructure\Pey\StandardWebhooks;
use Tests\Support\FixedClock;

function signed(array|string $payload, ?StandardWebhooks $signer = null, ?int $ts = null): array
{
    $signer ??= new StandardWebhooks('whsec_'.base64_encode('secreto-de-prueba'));
    $body = is_string($payload) ? $payload : json_encode($payload);
    $ts ??= (new FixedClock)->now()->getTimestamp();

    return [$body, ['webhook-id' => 'msg_1', 'webhook-timestamp' => (string) $ts, 'webhook-signature' => $signer->sign('msg_1', $ts, $body)]];
}

function reader(): PeyNotificationReader
{
    return new PeyNotificationReader(new StandardWebhooks('whsec_'.base64_encode('secreto-de-prueba')), new FixedClock);
}

it('traduce un pago por QR (contrato de docs.pey.mx/docs/webhooks/codi/qr)', function () {
    [$body, $headers] = signed([
        'type' => 'codi.qr.payment_received', 'amount' => 5.5, 'codiQrId' => 'abc123', 'transactionId' => 'TX1',
        'datePaid' => 1765569600, 'numRef' => '1234567',
        'metadata' => ['clabe' => '0000', 'externalMetadata' => ['poolId' => 'p1', 'n' => 3]],
    ]);

    $n = reader()->read($body, $headers);

    expect($n->isPayment)->toBeTrue()
        ->and($n->channel)->toBe(PaymentChannel::CodiQr)
        ->and($n->amount?->cents)->toBe(550)
        ->and($n->codiQrId)->toBe('abc123')
        ->and($n->externalMetadata)->toBe(['poolId' => 'p1', 'n' => '3'])
        ->and($n->paidAt?->getTimestamp())->toBe(1765569600);
});

it('traduce un pago por notificación (codi.pn.payment_received)', function () {
    [$body, $headers] = signed(['type' => 'codi.pn.payment_received', 'amount' => 5, 'transactionId' => 'TX2', 'datePaid' => 1765569600]);

    expect(reader()->read($body, $headers)->channel)->toBe(PaymentChannel::CodiPush);
});

it('reconoce otros eventos sin fallar (p. ej. bank.account.updated)', function () {
    [$body, $headers] = signed(['type' => 'bank.account.updated', 'clabe' => '0000']);
    $n = reader()->read($body, $headers);

    expect($n->isPayment)->toBeFalse()->and($n->eventType)->toBe('bank.account.updated');
});

it('rechaza contratos rotos con firma válida', function (array|string $payload) {
    [$body, $headers] = signed($payload);
    reader()->read($body, $headers);
})->with([
    'no es JSON' => ['hola'],
    'sin type' => [['amount' => 5]],
    'sin transactionId' => [['type' => 'codi.qr.payment_received', 'amount' => 5, 'datePaid' => 1]],
    'monto cero' => [['type' => 'codi.qr.payment_received', 'amount' => 0, 'transactionId' => 'T', 'datePaid' => 1]],
    'monto texto' => [['type' => 'codi.qr.payment_received', 'amount' => '5', 'transactionId' => 'T', 'datePaid' => 1]],
])->throws(MalformedNotification::class);

it('verifica la firma antes de leer el contenido', function () {
    [$body, $headers] = signed(['type' => 'codi.qr.payment_received'], new StandardWebhooks('whsec_'.base64_encode('otro')));
    reader()->read($body, $headers);
})->throws(InvalidSignature::class);

it('traduce una liga pagada (contrato de docs.pey.mx/docs/webhooks/payment-link/status-update)', function () {
    [$body, $headers] = signed([
        'apiKeyId' => 'k1', 'type' => 'payment_link.status_updated', 'paymentLinkId' => '01LINK', 'status' => 'PAID',
        'clientReferenceId' => 'pr-7', 'remainingAmount' => 0,
        'transactions' => [[
            'transactionId' => 'TXL', 'paymentMethod' => 'CARD', 'amount' => 6.1,
            'amountBreakdown' => ['base' => 5, 'tip' => 0, 'fee' => 1.1], 'metadata' => ['poolId' => 'p1', 'paymentRequestId' => 'otro'],
        ]],
    ]);

    $n = reader()->read($body, $headers);

    expect($n->isPayment)->toBeTrue()
        ->and($n->channel)->toBe(PaymentChannel::PaymentLink)
        ->and($n->transactionId)->toBe('TXL')
        ->and($n->amount?->cents)->toBe(500)
        ->and($n->externalMetadata)->toBe(['poolId' => 'p1', 'paymentRequestId' => 'pr-7']);
});

it('una liga en proceso o parcial no es un pago', function (string $status) {
    [$body, $headers] = signed(['type' => 'payment_link.status_updated', 'paymentLinkId' => '01LINK', 'status' => $status, 'transactions' => []]);

    expect(reader()->read($body, $headers)->isPayment)->toBeFalse();
})->with(['PROCESSING', 'PARTIAL']);

it('rechaza una liga pagada sin transacción', function () {
    [$body, $headers] = signed(['type' => 'payment_link.status_updated', 'status' => 'PAID', 'transactions' => []]);

    reader()->read($body, $headers);
})->throws(MalformedNotification::class);
