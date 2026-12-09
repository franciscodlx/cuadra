<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * Sin CoDi activo en la cuenta de Pey (ADR 0012): se cobra con tarjeta y nadie se queda con un lugar apartado
 * por un cobro que no podía existir.
 */

/** Pey en vivo con la cuenta sin CoDi; `$codi->on = true` simula que Pey lo activa. */
function codiOffInPey(): stdClass
{
    $codi = (object) ['on' => false];
    config(['cuadra.pey.mode' => 'live', 'cuadra.pey.api_key' => 'pk_live_x', 'cuadra.pey.webhook_secret' => 'whsec_'.base64_encode('s')]);
    Http::fake([
        'api.pey.mx/codi/*' => fn () => $codi->on
            ? Http::response(['id' => 'qr1', 'qrString' => '{"TYP":20}'])
            : Http::response(['error' => ['message' => 'API key does not have CoDi enabled']], 403),
        'api.pey.mx/payment-link/create' => Http::response(['id' => 'pl_1', 'url' => 'https://pay.pey.mx/l/pl_1']),
    ]);

    return $codi;
}

function codiCalls(): int
{
    return count(Http::recorded(fn (Request $r) => str_contains($r->url(), '/codi/')));
}

it('con PEY_CODI=off no se llama a Pey para CoDi ni se aparta el lugar', function () {
    codiOffInPey();
    config(['cuadra.pey.codi' => 'off']);
    $pool = openPool('workshop', ['seats' => 1]);

    payFor($pool['id'], ['name' => 'Tere'])->assertStatus(424)->assertJson(['type' => 'CODI_NOT_ENABLED']);
    payFor($pool['id'], ['name' => 'Tere', 'channel' => 'push', 'phone' => '5512345678'])->assertStatus(424);

    expect(codiCalls())->toBe(0)
        ->and(poolView($pool['id'])['totals']['seatsAvailable'])->toBe(1);

    $ticket = payFor($pool['id'], ['name' => 'Tere', 'channel' => 'link'])->assertCreated()->json();
    expect($ticket['channel'])->toBe('LINK')
        ->and($ticket['paymentUrl'])->toBe('https://pay.pey.mx/l/pl_1');
});

it('en auto, el primer rechazo de Pey basta: los siguientes van directo a tarjeta', function () {
    codiOffInPey();
    $pool = openPool('gift');

    payFor($pool['id'], ['name' => 'Lu', 'amount' => 100])->assertStatus(424)->assertJson(['type' => 'CODI_NOT_ENABLED']);
    payFor($pool['id'], ['name' => 'Lu', 'amount' => 100])->assertStatus(424);
    expect(codiCalls())->toBe(1);

    // Un cobro con tarjeta que sale bien no dice nada de CoDi: sigue apagado.
    payFor($pool['id'], ['name' => 'Lu', 'amount' => 100, 'channel' => 'link'])->assertCreated();
    expect($this->getJson('/healthz')->json('codi'))->toBe('auto-off');

    // Pasado el plazo se vuelve a probar CoDi con el siguiente cobro.
    $this->travel(11)->minutes();
    payFor($pool['id'], ['name' => 'Lu', 'amount' => 100])->assertStatus(424);
    expect(codiCalls())->toBe(2);
});

it('cuando Pey activa CoDi, el siguiente cobro lo vuelve a ofrecer', function () {
    $codi = codiOffInPey();
    $pool = openPool('gift');
    payFor($pool['id'], ['name' => 'Lu', 'amount' => 100])->assertStatus(424);

    $codi->on = true;
    $this->travel(11)->minutes();
    payFor($pool['id'], ['name' => 'Lu', 'amount' => 100])->assertCreated();

    expect($this->getJson('/healthz')->json('codi'))->toBe('auto-on');
});

it('las pantallas saben si hay CoDi y el operador ve por qué', function () {
    codiOffInPey();
    $pool = openPool('gift');
    $boot = function () use ($pool): array {
        preg_match('#id="cuadra-boot">(.+?)</script>#', (string) $this->get("/b/{$pool['id']}")->getContent(), $m);

        return json_decode($m[1] ?? '{}', true);
    };
    expect($boot()['codi'])->toBeTrue();

    payFor($pool['id'], ['name' => 'Lu', 'amount' => 100])->assertStatus(424);

    expect($boot()['codi'])->toBeFalse();
    $health = $this->getJson('/api/operator/health', admin())->assertOk()->json('codi');
    expect($health)->toMatchArray(['available' => false, 'mode' => 'auto'])
        ->and($health['last'])->toMatchArray(['ok' => false, 'kind' => 'codi_not_enabled']);
});
