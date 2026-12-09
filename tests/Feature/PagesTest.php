<?php

declare(strict_types=1);

use App\Application\Ports\WebhookInbox;

beforeEach(function (): void {
    config(['broadcasting.default' => 'reverb', 'cuadra.realtime' => ['key' => 'k', 'host' => 'rt.example', 'port' => 443, 'scheme' => 'https']]);
});

it('sirve cada pantalla con su configuración de arranque', function (string $url, string $page, ?string $pool, ?string $slot): void {
    $html = $this->get($url)->assertOk()->getContent();
    preg_match('#<script type="application/json" id="cuadra-boot">(.+?)</script>#', (string) $html, $m);
    $boot = json_decode($m[1] ?? '{}', true);

    expect($boot)->toMatchArray(['page' => $page, 'poolId' => $pool, 'slotId' => $slot, 'simulator' => true])
        ->and($boot['realtime'])->toBe(['key' => 'k', 'host' => 'rt.example', 'port' => 443, 'scheme' => 'https']);
})->with([
    'portada' => ['/', 'home', null, null],
    'organizador' => ['/organizar', 'organizer', null, null],
    'bolsa' => ['/b/abc123', 'pool', 'abc123', null],
    'liga personal' => ['/b/abc123/c/s1', 'pool', 'abc123', 's1'],
    'mesa' => ['/mesa/abc123', 'table', 'abc123', null],
    'mostrador' => ['/mostrador/abc123', 'counter', 'abc123', null],
]);

it('manda CSP que solo permite el WebSocket de Reverb', function (): void {
    $csp = (string) $this->get('/')->headers->get('Content-Security-Policy');

    expect($csp)->toContain("script-src 'self'")
        ->toContain('connect-src \'self\' wss://rt.example:443')
        ->toContain("frame-ancestors 'none'");
});

it('sin Reverb no ofrece tiempo real: las pantallas sondean', function (): void {
    config(['broadcasting.default' => 'log']);
    $html = (string) $this->get('/')->getContent();

    expect($html)->toContain('"realtime":null');
});

it('filtra los avisos del banco por bolsa', function (): void {
    $inbox = app(WebhookInbox::class);
    $inbox->record('d1', 'codi.qr.payment_received', 'applied', 'pool-a');
    $inbox->record('d2', 'codi.qr.payment_received', 'applied', 'pool-b');

    $this->getJson('/api/operator/webhooks?pool=pool-a', admin())
        ->assertOk()
        ->assertJsonCount(1, 'deliveries')
        ->assertJsonPath('deliveries.0.deliveryId', 'd1');
    $this->getJson('/api/operator/webhooks', admin())->assertJsonCount(2, 'deliveries');
});
