<?php

use App\Infrastructure\Pey\StandardWebhooks;
use App\Providers\CuadraServiceProvider;
use Illuminate\Support\Facades\DB;

/*
| El camino completo de producción: cobro emitido → el banco paga → webhook firmado → confirmación
| con Pey → libro por transactionId → cupo confirmado → hechos publicados.
*/

it('cada parte de la cuenta se confirma solo con su pago confirmado', function () {
    $pool = openPool('split');
    [$ana] = $pool['slots'];
    $ticket = payFor($pool['id'], ['slotId' => $ana['id']])->assertCreated()->json();

    expect($ticket)->toMatchArray(['channel' => 'CODI_QR', 'amountCents' => 30000, 'numRef' => $ana['reference']])
        ->and(slotNamed($pool['id'], 'Ana')['status'])->toBe('pending');

    expect(bankPays($ticket)['statuses'])->toBe([200]);

    expect(slotNamed($pool['id'], 'Ana'))->toMatchArray(['status' => 'paid', 'paidCents' => 30000])
        ->and($this->getJson("/api/payments/{$ticket['paymentRequestId']}")->json('slot.status'))->toBe('paid');
});

it('el mismo aviso repetido no cumple dos veces el cargo', function () {
    $pool = openPool('split');
    $ticket = payFor($pool['id'], ['slotId' => $pool['slots'][0]['id']])->json();

    expect(bankPays($ticket, deliveries: 4)['statuses'])->toBe([200, 200, 200, 200]);

    expect(slotNamed($pool['id'], 'Ana')['paidCents'])->toBe(30000)
        ->and(DB::table('charges')->count())->toBe(1)
        ->and(DB::table('webhook_deliveries')->value('repeats'))->toBe(3)
        ->and(DB::table('pool_events')->where('type', 'SlotPaid')->count())->toBe(1);
});

it('el mismo cargo con otro webhook-id tampoco cuenta dos veces (libro por transactionId)', function () {
    $pool = openPool('split');
    $ticket = payFor($pool['id'], ['slotId' => $pool['slots'][0]['id']])->json();
    $tx = bankPays($ticket)['transactionId'];
    $row = DB::table('sim_transactions')->where('id', $tx)->first();
    $body = json_encode(['type' => 'codi.qr.payment_received', 'amount' => 300, 'codiQrId' => $ticket['codiQrId'],
        'datePaid' => time(), 'transactionId' => $tx, 'metadata' => ['externalMetadata' => json_decode($row->metadata, true)]]);
    $signer = app(StandardWebhooks::class);

    $this->call('POST', '/webhooks/pey', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_WEBHOOK_ID' => 'msg_otro',
        'HTTP_WEBHOOK_TIMESTAMP' => (string) time(),
        'HTTP_WEBHOOK_SIGNATURE' => $signer->sign('msg_otro', time(), $body),
    ], content: $body)->assertOk()->assertJson(['outcome' => 'duplicate']);

    expect(slotNamed($pool['id'], 'Ana')['paidCents'])->toBe(30000);
});

it('rechaza avisos sin firma válida', function () {
    $this->call('POST', '/webhooks/pey', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_WEBHOOK_ID' => 'msg_1',
        'HTTP_WEBHOOK_TIMESTAMP' => (string) time(),
        'HTTP_WEBHOOK_SIGNATURE' => 'v1,firmafalsa',
    ], content: '{"type":"codi.qr.payment_received"}')->assertUnauthorized();

    expect(DB::table('webhook_deliveries')->count())->toBe(0);
});

it('si Pey aún no confirma la transacción, responde 503 para que reintente y no cumple nada', function () {
    $pool = openPool('split');
    $ticket = payFor($pool['id'], ['slotId' => $pool['slots'][0]['id']])->json();
    $body = json_encode(['type' => 'codi.qr.payment_received', 'amount' => 300, 'codiQrId' => $ticket['codiQrId'],
        'datePaid' => time(), 'transactionId' => 'tx-que-pey-no-conoce', 'metadata' => []]);
    $signer = new StandardWebhooks(CuadraServiceProvider::DEV_WEBHOOK_SECRET);

    $this->call('POST', '/webhooks/pey', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_WEBHOOK_ID' => 'msg_x',
        'HTTP_WEBHOOK_TIMESTAMP' => (string) time(),
        'HTTP_WEBHOOK_SIGNATURE' => $signer->sign('msg_x', time(), $body),
    ], content: $body)->assertStatus(503)->assertJson(['outcome' => 'unconfirmed']);

    expect(slotNamed($pool['id'], 'Ana')['status'])->toBe('pending')
        ->and(DB::table('webhook_deliveries')->count())->toBe(0);
});

it('manda el monto que confirma Pey, no el del aviso', function () {
    $pool = openPool('split');
    $ticket = payFor($pool['id'], ['slotId' => $pool['slots'][0]['id']])->json();
    // El banco cobra 120 aunque el QR era de 300: el aviso diría otra cosa, pero vale lo que dice Pey.
    bankPays($ticket, amount: 120);

    expect(slotNamed($pool['id'], 'Ana'))->toMatchArray(['status' => 'partial', 'paidCents' => 12000, 'remainingCents' => 18000]);
});

it('ignora pagos cuyo cupo en la metadata no coincide con el cobro', function () {
    $pool = openPool('split');
    $ticket = payFor($pool['id'], ['slotId' => $pool['slots'][0]['id']])->json();
    DB::table('sim_charges')->where('ref', $ticket['codiQrId'])->update(['metadata' => json_encode([
        'paymentRequestId' => $ticket['paymentRequestId'], 'slotId' => $pool['slots'][1]['id'],
    ])]);

    bankPays($ticket);

    expect(DB::table('webhook_deliveries')->value('outcome'))->toBe('unmatched')
        ->and(slotNamed($pool['id'], 'Ana')['status'])->toBe('pending')
        ->and(slotNamed($pool['id'], 'Beto')['status'])->toBe('pending');
});

it('el QR vigente del cupo se reutiliza; uno nuevo solo si cambió lo que falta', function () {
    $pool = openPool('invoices');
    $f101 = $pool['slots'][0]['id'];
    $first = payFor($pool['id'], ['slotId' => $f101])->json();
    expect(payFor($pool['id'], ['slotId' => $f101])->json('paymentRequestId'))->toBe($first['paymentRequestId']);

    bankPays($first, amount: 1000);
    $second = payFor($pool['id'], ['slotId' => $f101])->json();

    expect($second['paymentRequestId'])->not->toBe($first['paymentRequestId'])
        ->and($second['amountCents'])->toBe(80000);
});

it('paga por notificación al celular y por liga de pago con tarjeta', function () {
    $pool = openPool('split');
    $push = payAndSettle($pool['id'], ['slotId' => $pool['slots'][0]['id'], 'channel' => 'push', 'phone' => '55 1234 5678']);
    $link = payAndSettle($pool['id'], ['slotId' => $pool['slots'][1]['id'], 'channel' => 'link']);

    expect($push['phone'])->toBe('••••5678')
        ->and($link['paymentUrl'])->toContain('/b/'.$pool['id'].'?pago=')
        ->and(slotNamed($pool['id'], 'Ana')['status'])->toBe('paid')
        ->and(slotNamed($pool['id'], 'Beto')['status'])->toBe('paid');
});

it('la bitácora guarda cada hecho con secuencia para ponerse al día', function () {
    $pool = openPool('split');
    payAndSettle($pool['id'], ['slotId' => $pool['slots'][0]['id']]);

    $events = $this->getJson("/api/pools/{$pool['id']}/events?after=0")->assertOk()->json('events');
    $types = array_column($events, 'type');

    expect($types)->toBe(['PoolOpened', 'PaymentReceived', 'SlotPaid'])
        ->and($events[2]['payload'])->toMatchArray(['label' => 'Ana', 'totalPaidCents' => 30000, 'outstandingCents' => 60000])
        ->and(poolView($pool['id'])['lastSequence'])->toBe($events[2]['sequence']);
});
