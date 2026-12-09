<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Application\Agent\AgentMessage;
use App\Application\Agent\AgentReply;
use App\Application\Agent\ToolSpec;
use App\Application\Errors\AgentFailed;

/** Un modelo con herramientas (tool calling): Muse o el asistente guionado sin red. */
interface AgentModel
{
    /** muse | scripted */
    public function name(): string;

    /**
     * Una vuelta: dada la conversación, contesta con texto o pide herramientas.
     *
     * @param  list<AgentMessage>  $messages
     * @param  list<ToolSpec>  $tools
     *
     * @throws AgentFailed
     */
    public function respond(string $system, array $messages, array $tools): AgentReply;
}
