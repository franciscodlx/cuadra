<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Agent\PoolTools;
use App\Application\Errors\AgentFailed;
use App\Application\Evals\ProposalScorer;
use App\Application\UseCases\AssistOrganizer;
use App\Infrastructure\Agent\ScriptedAgentModel;
use App\Infrastructure\Muse\MuseAgentModel;
use App\Infrastructure\Muse\MuseClient;
use Illuminate\Console\Command;

/**
 * Evals del agente (ADR 0008): corre evals/agent.json y califica sin LLM-juez.
 * Sin respaldo: si Muse falla, el caso cuenta como fallido. Con --model=muse cuesta dinero.
 */
final class EvalAgent extends Command
{
    protected $signature = 'cuadra:evals
        {--model=scripted : scripted (sin red) o muse}
        {--min=1 : fracción mínima de casos que deben pasar (0 a 1)}
        {--case=* : solo estos casos}';

    protected $description = 'Evalúa al agente de quien organiza con el dataset evals/agent.json';

    public function handle(PoolTools $tools, MuseClient $muse): int
    {
        $model = (string) $this->option('model');
        if (! in_array($model, ['scripted', 'muse'], true)) {
            $this->error('--model debe ser scripted o muse');

            return self::INVALID;
        }
        /** @var array{cases: list<array{id: string, prompt: string, expect: array<string, mixed>}>} $dataset */
        $dataset = json_decode((string) file_get_contents(base_path('evals/agent.json')), true, flags: JSON_THROW_ON_ERROR);
        $only = (array) $this->option('case');
        $cases = array_values(array_filter($dataset['cases'], fn (array $c): bool => $only === [] || in_array($c['id'], $only, true)));

        $rows = [];
        $passed = 0;
        foreach ($cases as $case) {
            $agent = $model === 'muse' ? new MuseAgentModel($muse) : new ScriptedAgentModel;
            $assist = new AssistOrganizer($agent, $agent, $tools);
            $started = microtime(true);
            try {
                $failures = ProposalScorer::score($case['expect'], $assist->execute($case['prompt']));
            } catch (AgentFailed $e) {
                $failures = ['el modelo falló: '.$e->getMessage()];
            }
            $ms = (int) round((microtime(true) - $started) * 1000);
            $passed += $failures === [] ? 1 : 0;
            $rows[] = [$case['id'], $failures === [] ? '✓' : '✗', "{$ms} ms", implode(' · ', $failures)];
        }

        $this->table(['caso', '', 'tiempo', 'fallas'], $rows);
        $rate = $cases === [] ? 0 : $passed / count($cases);
        $min = (float) $this->option('min');
        $this->line(sprintf('%s: %d/%d (%.0f %%), mínimo %.0f %%', $model, $passed, count($cases), $rate * 100, $min * 100));

        return $rate >= $min ? self::SUCCESS : self::FAILURE;
    }
}
