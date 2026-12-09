<?php

declare(strict_types=1);

namespace App\Infrastructure\Muse;

use App\Application\Agent\AgentMessage;
use App\Application\Agent\AgentReply;
use App\Application\Agent\ToolCall;
use App\Application\Agent\ToolSpec;
use App\Application\Errors\AgentFailed;
use App\Application\Ports\AgentModel;

/**
 * Muse con herramientas (tool calling) y visión. Detalles del contrato (aprendidos en voice-agent):
 * - `tools` de tipo function y `tool_choice: auto`; los nombres no llevan puntos.
 * - El mensaje `assistant` que pidió herramientas viaja con sus `tool_calls` y cada resultado como
 *   mensaje `tool` con su `tool_call_id`, sin nada en medio.
 * - La foto va como parte `image_url` con una URL `data:` en el mensaje del usuario.
 */
final readonly class MuseAgentModel implements AgentModel
{
    public function __construct(private MuseClient $client, private int $maxCompletionTokens = 4000) {}

    public function name(): string
    {
        return 'muse';
    }

    public function respond(string $system, array $messages, array $tools): AgentReply
    {
        $message = $this->client->complete([
            'max_completion_tokens' => $this->maxCompletionTokens,
            'tools' => array_map(fn (ToolSpec $t): array => [
                'type' => 'function',
                'function' => ['name' => $t->name, 'description' => $t->description, 'parameters' => $t->parameters],
            ], $tools),
            'tool_choice' => 'auto',
            'messages' => [['role' => 'system', 'content' => $system], ...array_map(self::wire(...), $messages)],
        ]);

        $calls = [];
        foreach (is_array($message['tool_calls'] ?? null) ? $message['tool_calls'] : [] as $i => $call) {
            $fn = is_array($call) && is_array($call['function'] ?? null) ? $call['function'] : null;
            if ($fn === null || ! is_string($fn['name'] ?? null)) {
                throw new AgentFailed('Muse pidió una herramienta con formato inesperado');
            }
            $raw = $fn['arguments'] ?? '{}';
            $args = is_array($raw) ? $raw : json_decode(is_string($raw) && $raw !== '' ? $raw : '{}', true);
            $calls[] = new ToolCall(
                is_string($call['id'] ?? null) && $call['id'] !== '' ? $call['id'] : "call-{$i}",
                $fn['name'],
                // Argumentos que no son JSON: la herramienta los rechaza y Muse se corrige.
                is_array($args) ? $args : ['_invalid' => true],
            );
        }
        $content = $message['content'] ?? '';

        return new AgentReply(is_string($content) ? $content : '', $calls);
    }

    /** @return array<string, mixed> */
    private static function wire(AgentMessage $m): array
    {
        return match ($m->role) {
            'user' => [
                'role' => 'user',
                'content' => $m->photo === null ? $m->text : [
                    ['type' => 'text', 'text' => $m->text],
                    ['type' => 'image_url', 'image_url' => ['url' => $m->photo->dataUrl()]],
                ],
            ],
            'tool' => ['role' => 'tool', 'tool_call_id' => $m->toolCallId, 'content' => $m->text],
            default => array_filter([
                'role' => 'assistant',
                'content' => $m->text === '' && $m->toolCalls !== [] ? null : $m->text,
                'tool_calls' => $m->toolCalls === [] ? null : array_map(fn (ToolCall $c): array => [
                    'id' => $c->id,
                    'type' => 'function',
                    'function' => ['name' => $c->name, 'arguments' => json_encode((object) $c->arguments, JSON_UNESCAPED_UNICODE)],
                ], $m->toolCalls),
            ], fn (mixed $v): bool => $v !== null),
        };
    }
}
