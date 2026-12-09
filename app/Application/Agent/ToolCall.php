<?php

declare(strict_types=1);

namespace App\Application\Agent;

/** Lo que el modelo pidió ejecutar. Los argumentos son datos no confiables: cada herramienta los valida. */
final readonly class ToolCall
{
    /** @param array<string, mixed> $arguments */
    public function __construct(
        public string $id,
        public string $name,
        public array $arguments,
    ) {}
}
