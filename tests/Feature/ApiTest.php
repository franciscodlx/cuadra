<?php

use Illuminate\Support\Facades\DB;

it('abrir, cerrar y servir exigen el token del organizador', function () {
    $this->postJson('/api/pools', ['kind' => 'gift', 'title' => 'X', 'goal' => 10])->assertUnauthorized();
    $this->postJson('/api/pools', ['kind' => 'gift', 'title' => 'X', 'goal' => 10], ['Authorization' => 'Bearer otro'])->assertUnauthorized();
    $pool = openPool('meals');
    $this->postJson("/api/pools/{$pool['id']}/close")->assertUnauthorized();
    $this->postJson("/api/pools/{$pool['id']}/meals/serve")->assertUnauthorized();
    $this->getJson("/api/pools/{$pool['id']}/admin")->assertUnauthorized();
});

it('bloquea por un minuto tras muchos intentos con un token inválido', function () {
    foreach (range(1, 10) as $_) {
        $this->getJson('/api/pools', ['Authorization' => 'Bearer malo']);
    }

    $this->getJson('/api/pools', admin())->assertStatus(429);
});

it('valida lo que pide cada caso', function (array $body, string $field) {
    $this->postJson('/api/pools', $body, admin())->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'cuenta sin total' => [['kind' => 'split', 'title' => 'Cena', 'people' => [['name' => 'A'], ['name' => 'B']]], 'total'],
    'regalo sin meta' => [['kind' => 'gift', 'title' => 'Bici'], 'goal'],
    'taller sin lugares' => [['kind' => 'workshop', 'title' => 'Cerámica', 'price' => 10], 'seats'],
    'comidas sin precio' => [['kind' => 'meals', 'title' => 'Comedor'], 'price'],
    'cobranza sin facturas' => [['kind' => 'invoices', 'title' => 'Cobranza'], 'invoices'],
    'tipo desconocido' => [['kind' => 'rifa', 'title' => 'X'], 'kind'],
]);

it('traduce las reglas del negocio a 422 con un mensaje claro', function () {
    $this->postJson('/api/pools', ['kind' => 'split', 'title' => 'Cena', 'total' => 100, 'people' => [['name' => 'Solo']]], admin())
        ->assertUnprocessable()->assertJsonPath('error', 'Una cuenta se reparte entre 2 y 50 personas');
});

it('la vista pública de una cobranza no muestra las facturas de nadie; la liga personal sí muestra la suya', function () {
    $pool = openPool('invoices');
    $f101 = $pool['slots'][0];

    expect(poolView($pool['id'])['slots'])->toBe([])
        ->and(json_encode(poolView($pool['id'])))->not->toContain('Papelería Luna');
    $this->getJson("/api/pools/{$pool['id']}/slots/{$f101['id']}")->assertOk()
        ->assertJsonPath('slot.label', 'F-101')->assertJsonPath('slot.note', 'Papelería Luna');
    $this->getJson("/api/pools/{$pool['id']}/slots/noexiste")->assertNotFound();
});

it('en split y facturas hay que elegir un cupo existente', function () {
    $pool = openPool('split');

    payFor($pool['id'], ['name' => 'Intruso'])->assertUnprocessable()->assertJsonPath('error', 'Elige tu parte de la lista para pagarla');
    payFor($pool['id'], ['slotId' => 'de-otra-bolsa'])->assertUnprocessable();
});

it('no envía más de 3 notificaciones al mismo celular en 10 minutos', function () {
    $pool = openPool('gift');
    foreach (range(1, 3) as $i) {
        payFor($pool['id'], ['name' => "P{$i}", 'amount' => 10, 'channel' => 'push', 'phone' => '5512345678'])->assertCreated();
    }

    payFor($pool['id'], ['name' => 'P4', 'amount' => 10, 'channel' => 'push', 'phone' => '+52 55 1234 5678'])->assertStatus(429);
    payFor($pool['id'], ['name' => 'P5', 'amount' => 10, 'channel' => 'push', 'phone' => '5587654321'])->assertCreated();
});

it('rechaza webhooks enormes antes de verificar la firma', function () {
    $this->call('POST', '/webhooks/pey', server: ['CONTENT_TYPE' => 'application/json'], content: str_repeat('x', 70_000))
        ->assertStatus(413);
});

it('el simulador no existe en modo live', function () {
    config(['cuadra.pey.mode' => 'live', 'cuadra.pey.webhook_secret' => 'whsec_eA==']);

    $this->postJson('/api/simulator/payments', ['ref' => 'x'])->assertNotFound();
});

it('el panel muestra los avisos del banco con sus repeticiones', function () {
    $pool = openPool('split');
    bankPays(payFor($pool['id'], ['slotId' => $pool['slots'][0]['id']])->json(), deliveries: 2);

    $this->getJson('/api/operator/webhooks', admin())->assertOk()
        ->assertJsonPath('deliveries.0.outcome', 'applied')
        ->assertJsonPath('deliveries.0.repeats', 1);
});

it('lista las bolsas recientes para el organizador', function () {
    openPool('gift');
    openPool('meals');

    expect($this->getJson('/api/pools', admin())->assertOk()->json('pools'))->toHaveCount(2);
});

it('la demo de consola recorre los cinco casos sin errores', function () {
    $this->artisan('cuadra:demo')->assertSuccessful();

    expect(DB::table('pools')->count())->toBe(5)
        ->and(DB::table('slots')->where('status', 'overflow')->count())->toBe(1);
});
