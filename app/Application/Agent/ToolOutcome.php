<?php

declare(strict_types=1);

namespace App\Application\Agent;

/** Resultado de una herramienta: lo que ve el modelo (JSON), lo que ve la persona y, si hubo, la propuesta. */
final readonly class ToolOutcome
{
    /**
     * @param  array<string, mixed>  $content
     * @param  array<string, mixed>|null  $proposal
     */
    public function __construct(
        public bool $ok,
        public array $content,
        public string $summary,
        public ?array $proposal = null,
    ) {}

    public function json(): string
    {
        return json_encode(['ok' => $this->ok, ...$this->content], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
