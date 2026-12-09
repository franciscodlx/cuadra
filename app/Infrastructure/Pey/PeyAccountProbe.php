<?php

declare(strict_types=1);

namespace App\Infrastructure\Pey;

use App\Application\Ports\PaymentAccountProbe;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;

/**
 * Solo GET (ADR 0013):
 * - ¿la key sirve? → GET /transaction/{id inexistente}: 404 = Pey la aceptó; 401/403 = la rechazó.
 * - estado CoDi de la cuenta bancaria → GET /bank-account/{id} (codiStatus PENDING | PROCESSING | ACTIVE | ERROR).
 */
final readonly class PeyAccountProbe implements PaymentAccountProbe
{
    public function __construct(private Http $http, private string $baseUrl, private string $apiKey, private int $timeoutSeconds) {}

    public function keyAccepted(): ?bool
    {
        try {
            $status = $this->request()->get('/transaction/cuadra-diagnostico-no-existe')->status();
        } catch (ConnectionException) {
            return null;
        }

        return match (true) {
            $status === 401, $status === 403 => false,
            $status < 500 => true,
            default => null,
        };
    }

    public function bankAccount(string $bankAccountId): ?array
    {
        try {
            $response = $this->request()->get('/bank-account/'.rawurlencode($bankAccountId));
        } catch (ConnectionException) {
            return null;
        }
        $json = $response->successful() ? $response->json() : null;
        if (! is_array($json) || ! is_string($json['codiStatus'] ?? null)) {
            return null;
        }

        return [
            'codiStatus' => $json['codiStatus'],
            'errorMessage' => is_string($json['errorMessage'] ?? null) ? mb_substr($json['errorMessage'], 0, 200) : null,
        ];
    }

    private function request(): PendingRequest
    {
        return $this->http->baseUrl($this->baseUrl)->withToken($this->apiKey)->acceptJson()
            ->connectTimeout(3)->timeout($this->timeoutSeconds);
    }
}
