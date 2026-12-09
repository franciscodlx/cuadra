<?php

declare(strict_types=1);

namespace App\Application\Agent;

/** Un turno de la conversación con el agente, independiente del proveedor. */
final readonly class AgentMessage
{
    /** @param list<ToolCall> $toolCalls */
    private function __construct(
        public string $role,
        public string $text,
        public ?Photo $photo = null,
        public array $toolCalls = [],
        public ?string $toolCallId = null,
        public ?string $toolName = null,
    ) {}

    public static function user(string $text, ?Photo $photo = null): self
    {
        return new self('user', $text, $photo);
    }

    /** @param list<ToolCall> $toolCalls */
    public static function assistant(string $text, array $toolCalls = []): self
    {
        return new self('assistant', $text, toolCalls: $toolCalls);
    }

    /** Resultado de una herramienta, como JSON. */
    public static function tool(ToolCall $call, string $json): self
    {
        return new self('tool', $json, toolCallId: $call->id, toolName: $call->name);
    }

    public function isUser(): bool
    {
        return $this->role === 'user';
    }

    public function isTool(): bool
    {
        return $this->role === 'tool';
    }
}
