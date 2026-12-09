<?php

use App\Application\Ports\PaymentRequestRepository;
use App\Domain\Money;
use App\Infrastructure\Pey\PeySimulator;
use App\Infrastructure\Pey\WebhookDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\KernelWebhookDelivery;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

const ADMIN_TOKEN = 'test-admin-token';

/** @return array<string, string> */
function admin(): array
{
    return ['Authorization' => 'Bearer '.ADMIN_TOKEN];
}

/**
 * Abre una bolsa por la API con valores razonables por caso.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function openPool(string $kind, array $overrides = []): array
{
    $defaults = match ($kind) {
        'split' => ['title' => 'Cena de Lalo', 'total' => 900, 'people' => [['name' => 'Ana'], ['name' => 'Beto'], ['name' => 'Caro']]],
        'gift' => ['title' => 'Bici para la maestra Rosa', 'goal' => 500],
        'workshop' => ['title' => 'Taller de cerámica', 'seats' => 3, 'price' => 350, 'holdMinutes' => 5],
        'invoices' => ['title' => 'Cobranza de diciembre', 'invoices' => [
            ['folio' => 'F-101', 'customer' => 'Papelería Luna', 'amount' => 1800],
            ['folio' => 'F-102', 'customer' => 'Café Raíz', 'amount' => 950],
        ]],
        'meals' => ['title' => 'Comedor La Esquina', 'price' => 65],
        default => [],
    };

    return test()->postJson('/api/pools', ['kind' => $kind, ...$defaults, ...$overrides], admin())->assertCreated()->json();
}

/** @return array<string, mixed> */
function poolView(string $poolId, bool $organizer = false): array
{
    return test()->getJson($organizer ? "/api/pools/{$poolId}/admin" : "/api/pools/{$poolId}", $organizer ? admin() : [])->assertOk()->json();
}

/** @param array<string, mixed> $body */
function payFor(string $poolId, array $body = []): TestResponse
{
    return test()->postJson("/api/pools/{$poolId}/payments", ['channel' => 'qr', ...$body]);
}

/** El simulador entrega los webhooks al kernel de la app (mismo camino que producción). */
function simulator(): PeySimulator
{
    app()->instance(WebhookDelivery::class, new KernelWebhookDelivery);

    return app(PeySimulator::class);
}

/**
 * «Paga» un cobro emitido en el simulador.
 *
 * @param  array<string, mixed>  $ticket
 * @return array{transactionId: string, statuses: list<int>}
 */
function bankPays(array $ticket, int $deliveries = 1, ?float $amount = null): array
{
    $ref = $ticket['codiQrId'] ?? $ticket['paymentRequestId'];
    if ($ticket['channel'] !== 'CODI_QR') {
        $ref = (string) app(PaymentRequestRepository::class)->find($ticket['paymentRequestId'])?->providerTransactionId
            ?: (string) app(PaymentRequestRepository::class)->find($ticket['paymentRequestId'])?->paymentLinkId;
    }

    return simulator()->pay($ref, $amount, $deliveries);
}

/**
 * Emite el cobro y lo paga en un paso.
 *
 * @param  array<string, mixed>  $body
 * @return array<string, mixed> el ticket
 */
function payAndSettle(string $poolId, array $body = [], int $deliveries = 1, ?float $amount = null): array
{
    $ticket = payFor($poolId, $body)->assertCreated()->json();
    bankPays($ticket, $deliveries, $amount);

    return $ticket;
}

/** @return array<string, mixed> */
function slotNamed(string $poolId, string $label): array
{
    return collect(poolView($poolId, organizer: true)['slots'])->firstWhere('label', $label);
}

/**
 * Alguien paga con un QR que Cuadra no emitió (sin metadata): el aviso llega sin cobro que lo identifique.
 *
 * @return array{transactionId: string, statuses: list<int>}
 */
function strayPays(float $amount, ?string $concept = null, ?string $numRef = null, int $deliveries = 1): array
{
    $sim = simulator();
    $ref = $sim->issueForeignQr(Money::fromPesos($amount), $concept, $numRef);

    return $sim->pay($ref, null, $deliveries);
}
