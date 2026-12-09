<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/** @param array<string, mixed> $body */
function assist(array $body): TestResponse
{
    return test()->postJson('/api/agent/assist', $body, admin());
}

/** Una respuesta de chat completions de Muse. */
function museReply(string $content = '', array $toolCalls = []): array
{
    return ['choices' => [['finish_reason' => $toolCalls === [] ? 'stop' : 'tool_calls', 'message' => array_filter([
        'role' => 'assistant',
        'content' => $content,
        'tool_calls' => $toolCalls === [] ? null : array_map(fn (array $c, int $i) => [
            'id' => "call_{$i}", 'type' => 'function', 'function' => ['name' => $c[0], 'arguments' => json_encode($c[1])],
        ], $toolCalls, array_keys($toolCalls)),
    ], fn ($v) => $v !== null)]]];
}

function useMuse(): void
{
    config(['cuadra.agent.model' => 'muse', 'cuadra.muse.api_key' => 'test-key', 'cuadra.muse.base_url' => 'https://muse.test/v1']);
}

const PIXEL = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

describe('sin red (asistente guionado)', function () {
    it('propone la cuenta con partes exactas y NO crea nada', function () {
        $r = assist(['text' => 'Cena del viernes: $1,200 entre Ana, Luis y Sofi'])->assertOk()->json();

        expect($r['source'])->toBe('scripted')
            ->and($r['proposal'])->toMatchArray(['kind' => 'split', 'title' => 'Cena del viernes', 'total' => 1200])
            ->and(array_column($r['proposal']['preview'], 'amount'))->toBe([400, 400, 400])
            ->and(array_column($r['steps'], 'tool'))->toBe(['split_bill', 'propose_pool'])
            ->and($r['reply'])->toContain('Revísala')
            ->and(DB::table('pools')->count())->toBe(0);
    });

    it('la propuesta se confirma tal cual con el endpoint de siempre', function () {
        $proposal = assist(['text' => 'La comida de $850 entre Marco, Paty y Juan con 10% de propina'])->json('proposal');

        $pool = $this->postJson('/api/pools', $proposal, admin())->assertCreated()->json();

        expect(array_column($pool['slots'], 'dueCents'))->toBe([31168, 31166, 31166])
            ->and(DB::table('pools')->count())->toBe(1);
    });

    it('pregunta lo que falta en vez de inventarlo', function () {
        $r = assist(['text' => 'Vamos a dividir la cena entre Ana y Luis'])->assertOk()->json();

        expect($r['proposal'])->toBeNull()->and($r['reply'])->toBe('¿De cuánto es la cuenta?');
    });

    it('recuerda la conversación: el dato que faltaba llega en el siguiente turno', function () {
        $r = assist([
            'text' => 'Fueron $900',
            'history' => [
                ['role' => 'user', 'text' => 'Vamos a dividir la cena entre Ana y Luis'],
                ['role' => 'assistant', 'text' => '¿De cuánto es la cuenta?'],
            ],
        ])->json();

        expect($r['proposal'])->toMatchArray(['kind' => 'split', 'total' => 900]);
    });

    it('contesta cuánto falta en una bolsa con cifras del servidor', function () {
        $pool = openPool('split');
        payAndSettle($pool['id'], ['slotId' => $pool['slots'][0]['id']]);

        $r = assist(['text' => '¿Cuánto falta en la cena de Lalo?'])->json();

        expect($r['reply'])->toBe('En «Cena de Lalo» llevan $300.00 MXN y faltan $600.00 MXN. No han pagado: Beto, Caro.')
            ->and(array_column($r['steps'], 'tool'))->toBe(['list_pools', 'pool_status']);
    });

    it('sin Muse no puede leer la foto y lo dice', function () {
        $r = assist(['photo' => PIXEL])->assertOk()->json();

        expect($r['proposal'])->toBeNull()->and($r['reply'])->toContain('no puedo leer la foto');
    });
});

describe('validación y acceso', function () {
    it('solo quien organiza puede usar al agente', function () {
        $this->postJson('/api/agent/assist', ['text' => 'hola'])->assertUnauthorized();
    });

    it('pide texto o foto', function () {
        assist([])->assertUnprocessable()->assertJsonValidationErrors(['text']);
    });

    it('rechaza archivos que no son imagen', function () {
        assist(['photo' => 'data:application/pdf;base64,JVBERi0='])->assertUnprocessable()->assertJsonValidationErrors(['photo']);
        assist(['photo' => 'data:image/png;base64,***'])->assertUnprocessable()->assertJsonValidationErrors(['photo']);
    });

    it('limita los pedidos por minuto (cada uno cuesta llamadas a Muse)', function () {
        config(['cuadra.agent.rate_per_minute' => 2]);
        assist(['text' => 'hola'])->assertOk();
        assist(['text' => 'hola'])->assertOk();
        assist(['text' => 'hola'])->assertTooManyRequests()->assertJson(['error' => 'Muchos pedidos seguidos. Espera un minuto y vuelve a intentar.']);
    });
});

describe('con Muse', function () {
    it('manda herramientas y la foto, ejecuta lo que pide y devuelve la propuesta', function () {
        useMuse();
        Http::fake(['muse.test/*' => Http::sequence()
            ->push(museReply('', [['propose_pool', ['kind' => 'split', 'title' => 'Tacos', 'total' => 640, 'people' => [['name' => 'Ana'], ['name' => 'Beto']]]]]))
            ->push(museReply('Listo: $640 entre Ana y Beto. Revísala antes de abrirla.'))]);

        $r = assist(['text' => 'Repártelo entre Ana y Beto', 'photo' => PIXEL])->assertOk()->json();

        expect($r)->toMatchArray(['source' => 'muse', 'fellBack' => false, 'reply' => 'Listo: $640 entre Ana y Beto. Revísala antes de abrirla.'])
            ->and($r['proposal'])->toMatchArray(['kind' => 'split', 'title' => 'Tacos', 'total' => 640]);

        $sent = Http::recorded()->map(fn (array $pair) => $pair[0]->data())->all();
        expect($sent)->toHaveCount(2)
            ->and($sent[0]['model'])->toBe(config('cuadra.muse.model'))
            ->and($sent[0]['tool_choice'])->toBe('auto')
            ->and(array_column(array_column($sent[0]['tools'], 'function'), 'name'))->toBe(['split_bill', 'list_pools', 'pool_status', 'propose_pool'])
            ->and($sent[0]['messages'][0]['role'])->toBe('system')
            ->and($sent[0]['messages'][1]['content'][1])->toBe(['type' => 'image_url', 'image_url' => ['url' => PIXEL]])
            // La vuelta 2 lleva la llamada del asistente y el resultado con su tool_call_id, sin nada en medio.
            ->and($sent[1]['messages'][2]['tool_calls'][0]['id'])->toBe('call_0')
            ->and($sent[1]['messages'][3])->toMatchArray(['role' => 'tool', 'tool_call_id' => 'call_0'])
            ->and(json_decode($sent[1]['messages'][3]['content'], true)['ok'])->toBeTrue();
        Http::assertSent(fn (Request $req) => $req->hasHeader('Authorization', 'Bearer test-key'));
    });

    it('si su propuesta no cuadra, recibe los errores y se corrige', function () {
        useMuse();
        Http::fake(['muse.test/*' => Http::sequence()
            ->push(museReply('', [['propose_pool', ['kind' => 'workshop', 'title' => 'Yoga', 'seats' => 500, 'price' => 150]]]))
            ->push(museReply('', [['propose_pool', ['kind' => 'workshop', 'title' => 'Yoga', 'seats' => 20, 'price' => 150]]]))
            ->push(museReply('Listo.'))]);

        $r = assist(['text' => 'Yoga, 500 lugares a $150'])->json();

        expect($r['proposal'])->toMatchArray(['seats' => 20])
            ->and(array_column($r['steps'], 'ok'))->toBe([false, true]);
        $second = Http::recorded()[1][0]->data();
        expect(json_decode(end($second['messages'])['content'], true))->toBe(['ok' => false, 'errors' => ['seats debe ser un entero entre 1 y 200']]);
    });

    it('una herramienta que no existe no rompe nada', function () {
        useMuse();
        Http::fake(['muse.test/*' => Http::sequence()
            ->push(museReply('', [['create_pool', ['kind' => 'gift']]]))
            ->push(museReply('No puedo crear bolsas, solo proponerlas.'))]);

        $r = assist(['text' => 'Ábrela ya'])->json();

        expect($r['proposal'])->toBeNull()->and($r['steps'][0])->toMatchArray(['tool' => 'create_pool', 'ok' => false])
            ->and(DB::table('pools')->count())->toBe(0);
    });

    it('no se queda dando vueltas: corta después de las rondas permitidas', function () {
        useMuse();
        config(['cuadra.agent.max_rounds' => 3]);
        Http::fake(['muse.test/*' => Http::response(museReply('', [['list_pools', []]]))]);

        $r = assist(['text' => '¿Cómo van mis bolsas?'])->json();

        expect($r['steps'])->toHaveCount(3)->and($r['reply'])->toContain('¿Me das el total');
        Http::assertSentCount(3);
    });

    it('si Muse falla, contesta el asistente sin red y lo avisa', function () {
        useMuse();
        Http::fake(['muse.test/*' => Http::response(['error' => 'boom'], 500)]);

        $r = assist(['text' => 'Taller de cerámica, 12 lugares a $350'])->assertOk()->json();

        expect($r)->toMatchArray(['source' => 'scripted', 'fellBack' => true])
            ->and($r['proposal'])->toMatchArray(['kind' => 'workshop', 'seats' => 12, 'price' => 350]);
    });

    it('sin MODEL_API_KEY también responde el respaldo', function () {
        useMuse();
        config(['cuadra.muse.api_key' => '']);
        Http::fake();

        expect(assist(['text' => 'Regalo para Mariana, $3,000'])->json('fellBack'))->toBeTrue();
        Http::assertNothingSent();
    });
});

it('los evals del agente pasan con el asistente guionado (gate)', function () {
    $this->artisan('cuadra:evals')->expectsOutputToContain('scripted: 14/14 (100 %)')->assertSuccessful();
});
