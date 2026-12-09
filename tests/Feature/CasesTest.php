<?php

use App\Application\UseCases\ExpireHolds;
use Illuminate\Support\Facades\DB;

/*
| Los cinco casos del reto por la API, con el banco simulado.
*/

it('16 · la cuenta se cierra cuando todas pagan', function () {
    $pool = openPool('split');
    foreach ($pool['slots'] as $slot) {
        payAndSettle($pool['id'], ['slotId' => $slot['id']]);
    }

    expect(poolView($pool['id']))->toMatchArray(['status' => 'completed'])
        ->and(poolView($pool['id'])['totals'])->toMatchArray(['paidCents' => 90000, 'outstandingCents' => 0, 'slotsPaid' => 3]);
});

it('17 · el regalo llega a su meta y la página solo muestra aportaciones pagadas', function () {
    $pool = openPool('gift');
    payAndSettle($pool['id'], ['name' => 'Lu', 'amount' => 300, 'message' => '¡Gracias, maestra!']);
    payFor($pool['id'], ['name' => 'Memo', 'amount' => 50])->assertCreated(); // emitido, sin pagar
    payAndSettle($pool['id'], ['name' => 'Sofi', 'amount' => 200]);

    $view = poolView($pool['id']);
    expect($view['status'])->toBe('completed')
        ->and(array_column($view['slots'], 'label'))->toBe(['Lu', 'Sofi'])
        ->and($view['slots'][0]['note'])->toBe('¡Gracias, maestra!');
});

it('18 · el taller aparta, confirma al pagar y libera lo que vence', function () {
    $pool = openPool('workshop', ['seats' => 2]);
    $tere = payFor($pool['id'], ['name' => 'Tere'])->assertCreated()->json();
    payAndSettle($pool['id'], ['name' => 'Iván']);

    expect($tere['slot']['status'])->toBe('held')
        ->and($tere['expiresAt'])->toBe($tere['slot']['heldUntil'])
        ->and(poolView($pool['id'])['totals']['seatsAvailable'])->toBe(0);
    payFor($pool['id'], ['name' => 'Uri'])->assertUnprocessable()->assertJsonPath('error', 'Ya no hay lugares. Si alguien no paga a tiempo, su lugar se libera.');

    $this->travel(6)->minutes();
    app(ExpireHolds::class)->execute(); // lo corre el scheduler cada 5 s

    expect(slotNamed($pool['id'], 'Tere')['status'])->toBe('expired')
        ->and(poolView($pool['id'])['totals']['seatsAvailable'])->toBe(1);
    payAndSettle($pool['id'], ['name' => 'Uri']);

    // Tere paga tarde: su dinero queda por devolver, nunca un lugar de más.
    bankPays($tere);
    $view = poolView($pool['id'], organizer: true);
    expect($view['status'])->toBe('completed')
        ->and($view['totals'])->toMatchArray(['seatsPaid' => 2, 'seatsAvailable' => 0, 'refundsPending' => 1])
        ->and(slotNamed($pool['id'], 'Tere')['status'])->toBe('overflow')
        ->and(DB::table('pool_events')->where('type', 'RefundNeeded')->count())->toBe(1);
});

it('18 · nadie puede volver a cobrar un apartado vencido', function () {
    $pool = openPool('workshop');
    $tere = payFor($pool['id'], ['name' => 'Tere'])->json();
    $this->travel(6)->minutes();

    payFor($pool['id'], ['slotId' => $tere['slot']['id']])->assertUnprocessable()->assertJsonPath('error', 'Tu apartado venció. Aparta de nuevo si todavía hay lugar.');
});

it('19 · las facturas se marcan solas con abonos y pagos completos', function () {
    $pool = openPool('invoices');
    [$f101, $f102] = $pool['slots'];
    payAndSettle($pool['id'], ['slotId' => $f101['id']], amount: 1000);
    payAndSettle($pool['id'], ['slotId' => $f101['id']]);
    payAndSettle($pool['id'], ['slotId' => $f102['id'], 'channel' => 'link']);

    $view = poolView($pool['id'], organizer: true);
    expect($view['status'])->toBe('completed')
        ->and(array_column($view['slots'], 'status'))->toBe(['paid', 'paid'])
        ->and($view['slots'][0]['note'])->toBe('Papelería Luna');
});

it('19 · el organizador agrega facturas y cada una recibe su referencia de 7 dígitos', function () {
    $pool = openPool('invoices');

    $added = $this->postJson("/api/pools/{$pool['id']}/invoices", ['folio' => 'F-103', 'customer' => 'Taller Sol', 'amount' => 420], admin())
        ->assertCreated()->json();

    expect($added['reference'])->toMatch('/^\d{7}$/')
        ->and(count(poolView($pool['id'], organizer: true)['slots']))->toBe(3);
    $this->postJson("/api/pools/{$pool['id']}/invoices", ['folio' => 'f-103', 'amount' => 1], admin())->assertUnprocessable();
});

it('20 · el mostrador sirve solo comidas ya pagadas', function () {
    $pool = openPool('meals');
    payFor($pool['id'], ['name' => 'Pepe', 'units' => 3])->assertCreated(); // sin pagar
    $this->postJson("/api/pools/{$pool['id']}/meals/serve", [], admin())->assertUnprocessable();

    payAndSettle($pool['id'], ['name' => 'Doña Mary', 'units' => 2, 'message' => 'Buen provecho']);

    $this->postJson("/api/pools/{$pool['id']}/meals/serve", [], admin())->assertOk()
        ->assertJson(['sponsor' => 'Doña Mary', 'message' => 'Buen provecho', 'mealsAvailable' => 1]);
    $this->postJson("/api/pools/{$pool['id']}/meals/serve", [], admin())->assertOk()->assertJson(['mealsAvailable' => 0]);
    $this->postJson("/api/pools/{$pool['id']}/meals/serve", [], admin())->assertUnprocessable();
    expect(poolView($pool['id'])['totals'])->toMatchArray(['mealsServed' => 2, 'mealsAvailable' => 0]);
});

it('una bolsa cerrada no abre cupos nuevos, pero registra el dinero que ya se pagó', function () {
    $pool = openPool('gift');
    $lu = payFor($pool['id'], ['name' => 'Lu', 'amount' => 100])->json();
    $this->postJson("/api/pools/{$pool['id']}/close", [], admin())->assertOk()->assertJson(['status' => 'closed']);

    payFor($pool['id'], ['name' => 'Memo', 'amount' => 100])->assertUnprocessable();
    bankPays($lu);

    expect(poolView($pool['id'])['totals']['paidCents'])->toBe(10000);
});
