<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Application\Errors\AgentFailed;

/** Escribe la dedicatoria de la tarjeta colectiva del regalo a partir de los mensajes. */
interface CardWriter
{
    /** muse | scripted */
    public function name(): string;

    /**
     * @param  list<array{name: string, message: ?string}>  $contributors  quienes ya aportaron
     *
     * @throws AgentFailed
     */
    public function write(string $title, ?string $description, array $contributors): string;
}
