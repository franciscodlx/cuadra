<?php

use Illuminate\Support\Facades\DB;

it('después de pagos, duplicados, pagos sin dueño y un taller lleno, todo cuadra', function () {
    $split = openPool('split');
    payAndSettle($split['id'], ['slotId' => $split['slots'][0]['id']], deliveries: 3);
    $invoices = openPool('invoices');
    strayPays(950, 'F-102');
    strayPays(100, null, slotNamed($invoices['id'], 'F-101')['reference']);
    $workshop = openPool('workshop', ['seats' => 1]);
    payAndSettle($workshop['id'], ['name' => 'Iván']);
    payFor($workshop['id'], ['name' => 'Tere'])->assertStatus(422);

    $this->artisan('cuadra:audit --json')
        ->expectsOutputToContain('"ok":true')
        ->expectsOutputToContain('"pagos_sin_dueno":{"assigned":1,"pending":1}')
        ->expectsOutputToContain('"avisos_repetidos_bloqueados":2')
        ->assertSuccessful();
});

it('detecta un descuadre, un cupo inconsistente, un taller sobrevendido y un pago perdido', function () {
    $split = openPool('split');
    payAndSettle($split['id'], ['slotId' => $split['slots'][0]['id']]);
    $workshop = openPool('workshop', ['seats' => 1]);
    payAndSettle($workshop['id'], ['name' => 'Iván']);
    DB::table('slots')->where('id', $split['slots'][1]['id'])->update(['paid_cents' => 5]);
    DB::table('pools')->where('id', $workshop['id'])->update(['capacity' => 0]);
    DB::table('sim_transactions')->insert(['id' => 'perdido', 'ref' => 'x', 'amount_cents' => 100, 'metadata' => '{}', 'paid_at' => time()]);

    $this->artisan('cuadra:audit')
        ->expectsOutputToContain('✗ cada bolsa cuadra')
        ->expectsOutputToContain('✗ el estado de cada cupo coincide con su dinero')
        ->expectsOutputToContain('✗ ningún taller vendió más lugares que su capacidad')
        ->expectsOutputToContain('✗ cada pago del simulador está en el libro o por revisar')
        ->assertFailed();
});
