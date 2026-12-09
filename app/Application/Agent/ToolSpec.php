<?php

declare(strict_types=1);

namespace App\Application\Agent;

/** Una herramienta que el modelo puede pedir. `parameters` es un JSON Schema (objeto). */
final readonly class ToolSpec
{
    /** @param array<string, mixed> $parameters */
    public function __construct(
        public string $name,
        public string $description,
        public array $parameters,
    ) {}
}
