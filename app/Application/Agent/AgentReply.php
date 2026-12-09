<?php

declare(strict_types=1);

namespace App\Application\Agent;

/** Respuesta de una vuelta del modelo: texto para la persona y/o herramientas por ejecutar. */
final readonly class AgentReply
{
    /** @param list<ToolCall> $toolCalls */
    public function __construct(
        public string $text,
        public array $toolCalls = [],
    ) {}
}
