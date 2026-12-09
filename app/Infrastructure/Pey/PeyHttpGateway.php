<?php

declare(strict_types=1);

namespace App\Infrastructure\Pey;

use App\Application\Errors\PaymentProviderError;
use App\Application\Ports\CodiCharge;
use App\Application\Ports\ConfirmedTransaction;
use App\Application\Ports\PaymentGateway;
use App\Application\Ports\PaymentLinkCharge;
use App\Domain\Money;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Adaptador de la API real (https://api.pey.mx). Autenticación Bearer; montos en pesos.
 * Solo los GET se reintentan: crear un cobro dos veces no es seguro (Pey no tiene llave de idempotencia).
 */
final readonly class PeyHttpGateway implements PaymentGateway
{
    public function __construct(
        private Http $http,
        private string $baseUrl,
        #[\SensitiveParameter] private string $apiKey,
        private int $timeoutSeconds = 10,
    ) {}

    public function createQr(CodiCharge $charge): array
    {
        $body = $this->post('/codi/qr', [
            'amount' => $charge->amount->toPesos(),
            'concept' => $charge->concept,
            'numRef' => $charge->numRef,
            'expiration' => $charge->expiresInSeconds,
            'metadata' => $charge->metadata,
        ]);
        if (! is_string($body['id'] ?? null) || ! is_string($body['qrString'] ?? null)) {
            throw new PaymentProviderError('Respuesta inesperada de Pey al crear el QR');
        }

        return ['codiQrId' => $body['id'], 'qrString' => $body['qrString']];
    }

    public function sendPushNotification(CodiCharge $charge, string $phone): array
    {
        $body = $this->post('/codi/pn', [
            'amount' => $charge->amount->toPesos(),
            'phoneNumber' => $phone,
            'concept' => $charge->concept,
            'numRef' => $charge->numRef,
            'expiration' => $charge->expiresInSeconds,
            'metadata' => $charge->metadata,
        ]);
        if (! is_string($body['transactionId'] ?? null) || ! is_string($body['codiId'] ?? null)) {
            throw new PaymentProviderError('Respuesta inesperada de Pey al enviar la notificación');
        }

        return ['transactionId' => $body['transactionId'], 'codiId' => $body['codiId']];
    }

    public function getTransaction(string $transactionId): ?ConfirmedTransaction
    {
        $body = $this->get('/transaction/'.rawurlencode($transactionId));

        return $body === null ? null : self::toConfirmed($body);
    }

    public function listQrTransactions(string $codiQrId): array
    {
        $body = $this->get('/transaction/codi/qr/'.rawurlencode($codiQrId));
        $items = $body['items'] ?? [];
        if (! is_array($items)) {
            throw new PaymentProviderError('Respuesta inesperada de Pey al listar pagos del QR');
        }

        return array_values(array_map(
            fn (mixed $item): ConfirmedTransaction => self::toConfirmed(is_array($item) ? $item : []),
            $items,
        ));
    }

    public function createPaymentLink(PaymentLinkCharge $charge): array
    {
        $body = $this->post('/payment-link/create', [
            'amount' => $charge->amount->toPesos(),
            'successUrl' => $charge->successUrl,
            'backUrl' => $charge->backUrl,
            'clientReferenceId' => $charge->clientReferenceId,
            'metadata' => $charge->metadata,
        ]);
        if (! is_string($body['id'] ?? null) || ! is_string($body['url'] ?? null)) {
            throw new PaymentProviderError('Respuesta inesperada de Pey al crear la liga de pago');
        }

        return ['paymentLinkId' => $body['id'], 'url' => $body['url']];
    }

    /**
     * La liga trae sus transacciones, pero el estado que vale es el de GET /transaction/:id
     * (lo mismo que hacemos con el webhook): cada una se confirma por separado.
     */
    public function listPaymentLinkTransactions(string $paymentLinkId): array
    {
        $body = $this->get('/payment-link/'.rawurlencode($paymentLinkId));
        $items = $body['transactions'] ?? [];
        if (! is_array($items)) {
            throw new PaymentProviderError('Respuesta inesperada de Pey al leer la liga de pago');
        }
        $confirmed = [];
        foreach ($items as $item) {
            $id = is_array($item) ? ($item['transactionId'] ?? $item['id'] ?? null) : null;
            $tx = is_string($id) && $id !== '' ? $this->getTransaction($id) : null;
            if ($tx !== null) {
                $confirmed[] = $tx;
            }
        }

        return $confirmed;
    }

    /** @param array<mixed> $tx */
    private static function toConfirmed(array $tx): ConfirmedTransaction
    {
        $id = $tx['id'] ?? null;
        $status = $tx['status'] ?? null;
        $amount = $tx['amountBreakdown']['base'] ?? $tx['amount'] ?? null;
        // Solo PAID cuenta; cualquier otro estado (PENDING, o los de tarjeta) es «aún no pagado».
        if (! is_string($id) || ! is_string($status) || $status === '' || ! is_numeric($amount)) {
            throw new PaymentProviderError('Transacción de Pey con formato inesperado');
        }
        $datePaid = $tx['datePaid'] ?? null;
        $metadata = $tx['metadata']['externalMetadata'] ?? [];

        return new ConfirmedTransaction(
            id: $id,
            paid: $status === 'PAID',
            // base = lo que recibe el negocio; amount puede incluir la comisión que pagó el cliente.
            amount: Money::fromPesos($amount),
            paidAt: is_int($datePaid) ? (new \DateTimeImmutable)->setTimestamp($datePaid) : null,
            externalMetadata: PeyNotificationReader::stringify(is_array($metadata) ? $metadata : []),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<mixed>
     */
    private function post(string $path, array $payload): array
    {
        return $this->decode($this->send(fn (PendingRequest $r): Response => $r->post($path, $payload))) ?? [];
    }

    /** @return array<mixed>|null null si Pey responde 404. */
    private function get(string $path): ?array
    {
        $response = $this->send(fn (PendingRequest $r): Response => $r
            ->retry([200, 600], throw: false, when: fn (\Throwable $e): bool => $e instanceof ConnectionException)
            ->get($path));

        return $response->status() === 404 ? null : $this->decode($response);
    }

    /** @param \Closure(PendingRequest): Response $call */
    private function send(\Closure $call): Response
    {
        try {
            return $call($this->http
                ->baseUrl($this->baseUrl)
                ->withToken($this->apiKey)
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout($this->timeoutSeconds));
        } catch (ConnectionException $e) {
            throw new PaymentProviderError('Pey no respondió: '.$e->getMessage());
        }
    }

    /** @return array<mixed>|null */
    private function decode(Response $response): ?array
    {
        if ($response->status() === 404) {
            return null;
        }
        $json = $response->json();
        if (! $response->successful()) {
            $error = is_array($json) ? ($json['error'] ?? null) : null;
            throw new PaymentProviderError(
                is_array($error) && is_string($error['message'] ?? null) ? $error['message'] : "Pey respondió {$response->status()}",
                $response->status(),
                is_array($error) && is_string($error['type'] ?? null) ? $error['type'] : null,
            );
        }

        return is_array($json) ? $json : [];
    }
}
