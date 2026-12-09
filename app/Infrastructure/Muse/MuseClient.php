<?php

declare(strict_types=1);

namespace App\Infrastructure\Muse;

use App\Application\Errors\AgentFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\RequestException;

/**
 * Meta Muse (Meta Model API): `POST /chat/completions` compatible con OpenAI, mismo contrato que
 * Telón, voice-agent y muse-mcp-agent: Bearer MODEL_API_KEY, `reasoning_effort`,
 * `max_completion_tokens` (el razonamiento cuenta como salida: hay margen). Un reintento solo ante
 * 429/5xx/red. Cualquier falla es AgentFailed: quien llama decide el respaldo.
 */
final readonly class MuseClient
{
    public function __construct(
        private Http $http,
        #[\SensitiveParameter] private string $apiKey,
        private string $baseUrl,
        private string $model,
        private string $reasoningEffort = 'low',
        private float $timeoutSeconds = 30,
    ) {}

    /**
     * @param  array<string, mixed>  $body  sin model ni reasoning_effort
     * @return array<string, mixed> el `message` de la primera opción
     */
    public function complete(array $body): array
    {
        if ($this->apiKey === '') {
            throw new AgentFailed('Falta MODEL_API_KEY para Muse');
        }
        try {
            $response = $this->http
                ->withToken($this->apiKey)
                ->acceptJson()
                ->timeout($this->timeoutSeconds)
                ->connectTimeout(5)
                ->retry(2, 500, fn (\Throwable $e): bool => $e instanceof ConnectionException
                    || ($e instanceof RequestException && ($e->response->status() === 429 || $e->response->serverError())))
                ->post(rtrim($this->baseUrl, '/').'/chat/completions', [
                    'model' => $this->model,
                    'reasoning_effort' => in_array($this->reasoningEffort, ['low', 'medium', 'high'], true) ? $this->reasoningEffort : 'low',
                    ...$body,
                ])
                ->throw();
        } catch (RequestException $e) {
            throw new AgentFailed("Muse respondió {$e->response->status()}", previous: $e);
        } catch (\Throwable $e) {
            throw new AgentFailed('Muse no respondió: '.$e->getMessage(), previous: $e);
        }

        $choice = $response->json('choices.0');
        if (! is_array($choice) || ! is_array($choice['message'] ?? null)) {
            throw new AgentFailed('Muse no devolvió ninguna respuesta');
        }
        if (($choice['finish_reason'] ?? null) === 'length') {
            throw new AgentFailed('La respuesta de Muse se cortó por longitud');
        }
        if (is_string($choice['message']['refusal'] ?? null) && $choice['message']['refusal'] !== '') {
            throw new AgentFailed('Muse declinó responder');
        }

        /** @var array<string, mixed> */
        return $choice['message'];
    }
}
