<?php

declare(strict_types=1);
use App\Providers\CuadraServiceProvider;

beforeEach(function (): void {
    config([
        'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
        'cuadra.admin_token' => str_repeat('a', 24),
        'cuadra.pey.mode' => 'simulator',
        'cuadra.agent.model' => 'scripted',
    ]);
});

it('pasa en modo simulador sin llaves de Pey', function (): void {
    config(['cuadra.pey.api_key' => '', 'cuadra.pey.webhook_secret' => '']);

    $this->artisan('cuadra:preflight')
        ->expectsOutputToContain('Pey: simulador')
        ->assertSuccessful();
});

it('falla con un ADMIN_TOKEN corto', function (): void {
    config(['cuadra.admin_token' => 'corto']);

    $this->artisan('cuadra:preflight')
        ->expectsOutputToContain('✗ ADMIN_TOKEN de 16+ caracteres')
        ->assertFailed();
});

it('falla con un PEY_MODE desconocido', function (): void {
    config(['cuadra.pey.mode' => 'sandbox']);

    $this->artisan('cuadra:preflight')->assertFailed();
});

it('falla con un PEY_CODI desconocido (se trataría como auto sin avisar)', function (): void {
    config(['cuadra.pey.codi' => 'apagado']);

    $this->artisan('cuadra:preflight')->expectsOutputToContain('PEY_CODI es auto, on u off')->assertFailed();
});

it('en live exige key, secreto whsec_, https y confirmación con Pey', function (): void {
    config([
        'cuadra.pey.mode' => 'live',
        'cuadra.pey.api_key' => '',
        'cuadra.pey.webhook_secret' => 'otro-secreto',
        'app.url' => 'http://cuadra.test',
        'cuadra.pey.confirm_with_provider' => false,
    ]);

    $this->artisan('cuadra:preflight')
        ->expectsOutputToContain('✗ PEY_API_KEY (modo live)')
        ->expectsOutputToContain('✗ PEY_WEBHOOK_SECRET con prefijo whsec_ (modo live)')
        ->expectsOutputToContain('✗ APP_URL con https (modo live)')
        ->expectsOutputToContain('✗ Confirmar cada pago con Pey (modo live)')
        ->expectsOutputToContain('Pey: LIVE (dinero real)')
        ->assertFailed();
});

it('en live con todo completo pasa sin imprimir los secretos', function (): void {
    config([
        'cuadra.pey.mode' => 'live',
        'cuadra.pey.api_key' => 'pey_live_secreto123',
        'cuadra.pey.webhook_secret' => 'whsec_secreto456',
        'app.url' => 'https://cuadra.franciscodlx.dev',
        'cuadra.pey.confirm_with_provider' => true,
    ]);

    $this->artisan('cuadra:preflight')
        ->doesntExpectOutputToContain('secreto123')
        ->doesntExpectOutputToContain('secreto456')
        ->assertSuccessful();
});

it('sin MODEL_API_KEY con Muse solo avisa: el agente tiene respaldo guionado', function (): void {
    config(['cuadra.agent.model' => 'muse', 'cuadra.muse.api_key' => '']);

    $this->artisan('cuadra:preflight')
        ->expectsOutputToContain('! MODEL_API_KEY para Muse')
        ->assertSuccessful();
});

it('el simulador entrega a la URL interna si se configura, si no a APP_URL', function (): void {
    config(['app.url' => 'https://cuadra.example/', 'cuadra.pey.simulator_webhook_url' => '']);
    expect(CuadraServiceProvider::simulatorWebhookUrl())->toBe('https://cuadra.example/webhooks/pey');

    config(['cuadra.pey.simulator_webhook_url' => 'http://web:7280/webhooks/pey']);
    expect(CuadraServiceProvider::simulatorWebhookUrl())->toBe('http://web:7280/webhooks/pey');
});
