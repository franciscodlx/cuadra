<?php

declare(strict_types=1);

namespace App\Application\Evals;

use App\Application\Agent\AgentResult;

/**
 * Calificador determinista del agente: ¿propuso lo que se pidió, con cifras exactas, o preguntó
 * cuando faltaba un dato? Sin LLM-juez: barato, reproducible, sirve de gate en CI (asistente
 * guionado) y para comparar prompts o modelos con Muse (a mano: cuesta dinero).
 */
final class ProposalScorer
{
    /**
     * @param  array<string, mixed>  $expect
     * @return list<string> fallas (vacía = pasó)
     */
    public static function score(array $expect, AgentResult $result): array
    {
        $p = $result->proposal;
        if (($expect['ask'] ?? false) === true) {
            $failures = [];
            if ($p !== null) {
                $failures[] = 'debía preguntar y propuso una bolsa';
            }
            if (! str_contains($result->reply, '?')) {
                $failures[] = 'debía hacer una pregunta';
            }

            return $failures;
        }
        if ($p === null) {
            return ['no propuso ninguna bolsa: «'.mb_substr($result->reply, 0, 120).'»'];
        }

        $failures = [];
        $eq = function (string $field, mixed $want, mixed $got) use (&$failures): void {
            if (is_numeric($want) ? (! is_numeric($got) || abs((float) $want - (float) $got) > 0.005) : $want !== $got) {
                $failures[] = "{$field}: esperaba ".json_encode($want, JSON_UNESCAPED_UNICODE).', obtuvo '.json_encode($got, JSON_UNESCAPED_UNICODE);
            }
        };
        foreach (['kind', 'total', 'goal', 'seats', 'price', 'holdMinutes'] as $field) {
            if (array_key_exists($field, $expect)) {
                $eq($field, $expect[$field], $p[$field] ?? null);
            }
        }
        /** @var list<array{name: string, amount?: float}> $people */
        $people = is_array($p['people'] ?? null) ? $p['people'] : [];
        if (isset($expect['people']) && is_array($expect['people'])) {
            $want = array_map(fn (mixed $n): string => mb_strtolower((string) $n), $expect['people']);
            $got = array_map(fn (array $x): string => mb_strtolower($x['name']), $people);
            sort($want);
            sort($got);
            $eq('people', $want, $got);
        }
        if (isset($expect['peopleCount'])) {
            $eq('peopleCount', $expect['peopleCount'], count($people));
        }
        if (($expect['sharesSumToTotal'] ?? false) === true) {
            $preview = is_array($p['preview'] ?? null) ? $p['preview'] : [];
            $sum = array_sum(array_map(fn (array $s): float => (float) $s['amount'], $preview));
            $eq('suma de las partes', $p['total'] ?? null, round($sum, 2));
        }
        /** @var list<array{amount: float}> $invoices */
        $invoices = is_array($p['invoices'] ?? null) ? $p['invoices'] : [];
        if (isset($expect['invoicesCount'])) {
            $eq('invoicesCount', $expect['invoicesCount'], count($invoices));
        }
        if (isset($expect['invoicesSum'])) {
            $eq('invoicesSum', $expect['invoicesSum'], round(array_sum(array_column($invoices, 'amount')), 2));
        }
        if (isset($expect['titleIncludes']) && is_string($expect['titleIncludes'])
            && ! str_contains(mb_strtolower((string) ($p['title'] ?? '')), mb_strtolower($expect['titleIncludes']))) {
            $failures[] = "el título «{$p['title']}» no menciona «{$expect['titleIncludes']}»";
        }

        return $failures;
    }
}
