<?php

declare(strict_types=1);

namespace App\Application\Agent;

/**
 * Lo que devuelve el agente: una respuesta y, si alcanzó, una propuesta de bolsa YA validada con las
 * reglas del dominio. La propuesta tiene la forma del cuerpo de `POST /api/pools`: confirmarla es
 * enviarla tal cual (o ajustarla en el formulario). El agente nunca la crea.
 */
final readonly class AgentResult
{
    /**
     * @param  array<string, mixed>|null  $proposal
     * @param  list<array{tool: string, ok: bool, summary: string}>  $steps
     */
    public function __construct(
        public string $reply,
        public ?array $proposal,
        public array $steps,
        /** muse | scripted */
        public string $source,
        /** true si Muse falló y respondió el asistente sin red. */
        public bool $fellBack = false,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'reply' => $this->reply,
            'proposal' => $this->proposal,
            'steps' => $this->steps,
            'source' => $this->source,
            'fellBack' => $this->fellBack,
        ];
    }
}
