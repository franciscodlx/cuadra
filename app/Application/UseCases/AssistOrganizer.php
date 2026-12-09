<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Agent\AgentMessage;
use App\Application\Agent\AgentPrompt;
use App\Application\Agent\AgentResult;
use App\Application\Agent\Photo;
use App\Application\Agent\PoolTools;
use App\Application\Errors\AgentFailed;
use App\Application\Ports\AgentModel;

/**
 * El agente de quien organiza (ADR 0008): conversa con Muse, ejecuta en el servidor las
 * herramientas que pide (solo lectura y cálculo) y regresa una PROPUESTA validada. Nada se crea ni
 * se cobra aquí: la persona confirma con `POST /api/pools`.
 *
 * Si Muse falla, contesta el asistente guionado (sin red) para que la pantalla nunca se quede sin
 * respuesta; las herramientas son de solo lectura, así que repetir la conversación es seguro.
 */
final readonly class AssistOrganizer
{
    public const int MAX_TOOL_CALLS_PER_ROUND = 6;

    public const int MAX_HISTORY = 12;

    public function __construct(
        private AgentModel $model,
        private AgentModel $fallback,
        private PoolTools $tools,
        private int $maxRounds = 6,
    ) {}

    /** @param list<array{role: string, text: string}> $history turnos previos (solo texto) */
    public function execute(string $text, ?Photo $photo = null, array $history = []): AgentResult
    {
        $messages = [];
        foreach (array_slice($history, -self::MAX_HISTORY) as $turn) {
            $messages[] = $turn['role'] === 'assistant' ? AgentMessage::assistant($turn['text']) : AgentMessage::user($turn['text']);
        }
        $text = trim($text);
        $messages[] = AgentMessage::user($text === '' ? 'Arma la bolsa con la foto.' : $text, $photo);

        try {
            return $this->run($this->model, $messages, false);
        } catch (AgentFailed $e) {
            if ($this->fallback->name() === $this->model->name()) {
                throw $e;
            }

            return $this->run($this->fallback, $messages, true);
        }
    }

    /** @param list<AgentMessage> $messages */
    private function run(AgentModel $model, array $messages, bool $fellBack): AgentResult
    {
        $proposal = null;
        $steps = [];
        $specs = $this->tools->specs();
        for ($round = 0; $round < $this->maxRounds; $round++) {
            $reply = $model->respond(AgentPrompt::SYSTEM, $messages, $specs);
            if ($reply->toolCalls === []) {
                return new AgentResult(self::clean($reply->text, $proposal !== null), $proposal, $steps, $model->name(), $fellBack);
            }
            $messages[] = AgentMessage::assistant($reply->text, $reply->toolCalls);
            foreach ($reply->toolCalls as $i => $call) {
                if ($i >= self::MAX_TOOL_CALLS_PER_ROUND) {
                    // Toda llamada necesita respuesta (lo exige la API), aunque sea para negarla.
                    $messages[] = AgentMessage::tool($call, '{"ok":false,"error":"Demasiadas herramientas en una vuelta"}');

                    continue;
                }
                $outcome = $this->tools->run($call);
                $steps[] = ['tool' => $call->name, 'ok' => $outcome->ok, 'summary' => $outcome->summary];
                if ($outcome->proposal !== null) {
                    $proposal = $outcome->proposal;
                }
                $messages[] = AgentMessage::tool($call, $outcome->json());
            }
        }

        return new AgentResult(
            $proposal !== null ? 'Te dejo la propuesta: revísala antes de abrirla.' : 'No alcancé a armar la bolsa. ¿Me das el total y quiénes pagan?',
            $proposal,
            $steps,
            $model->name(),
            $fellBack,
        );
    }

    private static function clean(string $text, bool $hasProposal): string
    {
        $text = trim((string) preg_replace('/\*\*|`/u', '', $text));
        if ($text !== '') {
            return mb_substr($text, 0, 1200);
        }

        return $hasProposal ? 'Te dejo la propuesta: revísala antes de abrirla.' : '¿Me cuentas qué quieres cobrar?';
    }
}
