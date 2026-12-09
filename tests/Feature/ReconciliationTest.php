<?php

use App\Infrastructure\Pey\StandardWebhooks;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;

it('encuentra el pago cuyo aviso se perdió', function () {
    $pool = openPool('split');
    $ticket = payFor($pool['id'], ['slotId' => $pool['slots'][0]['id']])->json();
    bankPays($ticket, deliveries: 0);
    expect(slotNamed($pool['id'], 'Ana')['status'])->toBe('pending');

    $this->postJson('/api/operator/reconcile', [], admin())->assertOk()->assertJson(['applied' => 1]);

    expect(slotNamed($pool['id'], 'Ana')['status'])->toBe('paid');
});

it('si el aviso llega después de conciliar, no cuenta dos veces', function () {
    $pool = openPool('split');
    $ticket = payFor($pool['id'], ['slotId' => $pool['slots'][0]['id']])->json();
    $tx = bankPays($ticket, deliveries: 0)['transactionId'];
    $this->postJson('/api/operator/reconcile', [], admin())->assertJson(['applied' => 1]);

    // Pey reintenta el aviso del mismo cargo.
    $row = DB::table('sim_transactions')->where('id', $tx)->first();
    $body = json_encode(['type' => 'codi.qr.payment_received', 'amount' => 300, 'codiQrId' => $ticket['codiQrId'], 'datePaid' => time(),
        'transactionId' => $tx, 'metadata' => ['externalMetadata' => json_decode($row->metadata, true)]]);
    $signer = app(StandardWebhooks::class);
    $this->call('POST', '/webhooks/pey', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_WEBHOOK_ID' => 'msg_tarde',
        'HTTP_WEBHOOK_TIMESTAMP' => (string) time(), 'HTTP_WEBHOOK_SIGNATURE' => $signer->sign('msg_tarde', time(), $body)], content: $body)
        ->assertJson(['outcome' => 'duplicate']);

    expect(slotNamed($pool['id'], 'Ana')['paidCents'])->toBe(30000)
        ->and(DB::table('charges')->count())->toBe(1);
});

it('conciliar dos veces no cambia nada', function () {
    $pool = openPool('workshop');
    $ticket = payFor($pool['id'], ['name' => 'Tere', 'channel' => 'push', 'phone' => '5512345678'])->json();
    bankPays($ticket, deliveries: 0);

    $this->postJson('/api/operator/reconcile', [], admin())->assertJson(['applied' => 1]);
    $this->postJson('/api/operator/reconcile', [], admin())->assertJson(['applied' => 0]);

    expect(slotNamed($pool['id'], 'Tere')['status'])->toBe('paid');
});

it('el scheduler concilia cada 30 s y libera apartados cada 5 s', function () {
    $tasks = collect(app(Schedule::class)->events())
        ->mapWithKeys(fn ($e) => [$e->description => $e->expression.' '.$e->repeatSeconds]);

    expect($tasks->all())->toMatchArray([
        'cuadra:reconcile-payments' => '* * * * * 30',
        'cuadra:expire-holds' => '* * * * * 5',
    ]);
});
