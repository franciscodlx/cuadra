<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Ports\SlotDirectory;
use App\Application\Ports\StrayPaymentRepository;
use App\Application\Reconciliation\RuleMatcher;
use App\Application\Reconciliation\SlotCandidate;
use App\Application\UseCases\SuggestStrayMatch;
use App\Domain\Money;
use App\Domain\PaymentChannel;
use App\Domain\PoolKind;
use App\Domain\StrayPayment;
use App\Infrastructure\Agent\ScriptedPaymentMatcher;
use App\Infrastructure\Muse\MuseClient;
use App\Infrastructure\Muse\MusePaymentMatcher;
use Illuminate\Console\Command;

/**
 * Evals de la conciliación (ADR 0010): corre evals/matcher.json por el mismo SuggestStrayMatch que la API
 * y califica sin LLM-juez. Si Muse falla, el caso cuenta como fallido. Con --model=muse cuesta dinero.
 */
final class EvalMatcher extends Command
{
    protected $signature = 'cuadra:evals-conciliacion
        {--model=scripted : scripted (las reglas, sin red) o muse}
        {--min=1 : fracción mínima de casos que deben pasar (0 a 1)}';

    protected $description = 'Evalúa las sugerencias para pagos sin dueño con el dataset evals/matcher.json';

    public function handle(StrayPaymentRepository $strays, SlotDirectory $slots, MuseClient $muse): int
    {
        $model = (string) $this->option('model');
        if (! in_array($model, ['scripted', 'muse'], true)) {
            $this->error('--model debe ser scripted o muse');

            return self::INVALID;
        }
        /** @var array{candidates: list<array<string, mixed>>, cases: list<array{id: string, level: string, payment: array<string, mixed>, expect: array<string, mixed>}>} $dataset */
        $dataset = json_decode((string) file_get_contents(base_path('evals/matcher.json')), true, flags: JSON_THROW_ON_ERROR);
        $candidates = array_map(fn (array $c): SlotCandidate => new SlotCandidate(
            'p-'.md5((string) $c['pool']), (string) $c['pool'], PoolKind::from((string) $c['kind']), (string) $c['id'], (string) $c['label'],
            $c['note'] === null ? null : (string) $c['note'], (string) $c['reference'], Money::fromPesos((float) $c['due']), Money::fromPesos((float) $c['remaining']),
        ), $dataset['candidates']);
        $rules = new RuleMatcher;
        $matcher = $model === 'muse' ? new MusePaymentMatcher($muse) : new ScriptedPaymentMatcher($rules);
        $suggest = new SuggestStrayMatch($strays, $slots, $rules, $matcher);
        // Las reglas solo responden por los casos a su alcance; Muse, por todos.
        $cases = array_values(array_filter($dataset['cases'], fn (array $c): bool => $model === 'muse' || $c['level'] === 'reglas'));

        $rows = [];
        $passed = 0;
        $now = new \DateTimeImmutable;
        foreach ($cases as $case) {
            $p = $case['payment'];
            $stray = StrayPayment::arrived('eval-'.$case['id'], Money::fromPesos((float) $p['amount']), PaymentChannel::CodiQr, $now,
                isset($p['numRef']) ? (string) $p['numRef'] : null, (string) ($p['concept'] ?? ''), null, 'eval', $now);
            $started = microtime(true);
            $out = $suggest->suggest($stray, $candidates);
            $ms = (int) round((microtime(true) - $started) * 1000);
            $labels = array_map(fn (array $s): string => (string) $s['label'], $out['suggestions']);
            $failure = match (true) {
                $out['fellBack'] => 'el modelo falló (quedaron las reglas)',
                isset($case['expect']['top']) && ($labels[0] ?? null) !== $case['expect']['top'] => 'esperaba '.$case['expect']['top'].', sugirió '.($labels === [] ? 'nada' : implode(', ', $labels)),
                ($case['expect']['none'] ?? false) === true && $labels !== [] => 'esperaba ninguna, sugirió '.implode(', ', $labels),
                default => null,
            };
            $passed += $failure === null ? 1 : 0;
            $rows[] = [$case['id'], $case['level'], $failure === null ? '✓' : '✗', "{$ms} ms", $failure ?? ''];
        }

        $this->table(['caso', 'nivel', '', 'tiempo', 'falla'], $rows);
        $rate = $cases === [] ? 0 : $passed / count($cases);
        $min = (float) $this->option('min');
        $this->line(sprintf('%s: %d/%d (%.0f %%), mínimo %.0f %%', $model, $passed, count($cases), $rate * 100, $min * 100));

        return $rate >= $min ? self::SUCCESS : self::FAILURE;
    }
}
