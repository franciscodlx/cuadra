<?php

use Illuminate\Support\Facades\Http;

function giftWithMessages(): array
{
    $pool = openPool('gift');
    payAndSettle($pool['id'], ['name' => 'Lu', 'amount' => 300, 'message' => '¡Gracias, maestra!']);
    payAndSettle($pool['id'], ['name' => 'Memo', 'amount' => 100]);
    payFor($pool['id'], ['name' => 'Nadie', 'amount' => 50, 'message' => 'no pagó'])->assertCreated();

    return $pool;
}

it('propone la dedicatoria solo con quienes ya pagaron, sin guardarla', function () {
    $pool = giftWithMessages();

    $draft = $this->postJson("/api/pools/{$pool['id']}/dedication/draft", [], admin())->assertOk()->json();

    expect($draft)->toBe([
        'text' => 'Bici para la maestra Rosa: con mucho cariño de Lu y Memo. «¡Gracias, maestra!»',
        'source' => 'scripted',
        'fellBack' => false,
    ])->and(poolView($pool['id'])['dedication'])->toBeNull();
});

it('quien organiza la confirma (editada) y aparece en la bolsa y en la bitácora', function () {
    $pool = giftWithMessages();

    $this->putJson("/api/pools/{$pool['id']}/dedication", ['text' => 'Maestra Rosa: ¡gracias por todo!'], admin())
        ->assertOk()->assertJson(['dedication' => 'Maestra Rosa: ¡gracias por todo!']);

    $events = $this->getJson("/api/pools/{$pool['id']}/events")->json('events');
    expect(poolView($pool['id'])['dedication'])->toBe('Maestra Rosa: ¡gracias por todo!')
        ->and(end($events)['type'])->toBe('CardDedicated');
});

it('Muse escribe la dedicatoria con los mensajes como datos', function () {
    config(['cuadra.agent.model' => 'muse', 'cuadra.muse.api_key' => 'k', 'cuadra.muse.base_url' => 'https://muse.test/v1']);
    Http::fake(['muse.test/*' => Http::response(['choices' => [['finish_reason' => 'stop', 'message' => [
        'content' => json_encode(['dedication' => 'Querida maestra Rosa: Lu y Memo le regalan esta bici con todo su cariño.']),
    ]]]])]);
    $pool = giftWithMessages();

    $draft = $this->postJson("/api/pools/{$pool['id']}/dedication/draft", [], admin())->json();

    expect($draft)->toMatchArray(['source' => 'muse', 'text' => 'Querida maestra Rosa: Lu y Memo le regalan esta bici con todo su cariño.']);
    $body = Http::recorded()[0][0]->data();
    expect($body['response_format']['json_schema']['name'])->toBe('tarjeta')
        ->and($body['messages'][1]['content'])->toContain("<mensajes>\n- Lu: «¡Gracias, maestra!»\n- Memo\n</mensajes>")
        ->and($body['messages'][1]['content'])->not->toContain('Nadie');
});

it('si Muse falla, la propone la plantilla', function () {
    config(['cuadra.agent.model' => 'muse', 'cuadra.muse.api_key' => 'k', 'cuadra.muse.base_url' => 'https://muse.test/v1']);
    Http::fake(['muse.test/*' => Http::response([], 503)]);
    $pool = giftWithMessages();

    expect($this->postJson("/api/pools/{$pool['id']}/dedication/draft", [], admin())->json())
        ->toMatchArray(['source' => 'scripted', 'fellBack' => true]);
});

it('no hay tarjeta sin aportaciones, ni fuera del regalo, ni sin token', function () {
    $gift = openPool('gift');
    $meals = openPool('meals');

    $this->postJson("/api/pools/{$gift['id']}/dedication/draft", [], admin())->assertUnprocessable()->assertJsonPath('error', fn ($e) => str_contains($e, 'nadie aporta'));
    $this->putJson("/api/pools/{$meals['id']}/dedication", ['text' => 'hola'], admin())->assertUnprocessable();
    $this->putJson("/api/pools/{$gift['id']}/dedication", ['text' => 'hola'])->assertUnauthorized();
    $this->putJson("/api/pools/{$gift['id']}/dedication", ['text' => str_repeat('a', 601)], admin())->assertUnprocessable();
});
