<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Errors\AgentFailed;
use App\Application\Errors\NotFound;
use App\Application\Ports\PaymentMatcher;
use App\Application\Ports\SlotDirectory;
use App\Application\Ports\StrayPaymentRepository;
use App\Application\Reconciliation\MatchSuggestion;
use App\Application\Reconciliation\RuleMatcher;
use App\Application\Reconciliation\SlotCandidate;
use App\Domain\DomainError;
use App\Domain\StrayPayment;
use App\Domain\StrayStatus;

/**
 * Le pide a Muse que ordene los cupos para un pago sin dueño (ADR 0010). Muse solo ve una lista corta
 * de cupos reales y solo puede elegir entre ellos: un id inventado se descarta. Si falla, quedan las
 * reglas. Nada se aplica: la sugerencia la confirma quien organiza con «Asignar».
 */
final readonly class SuggestStrayMatch
{
    public const int SHORTLIST = 12;

    public function __construct(
        private StrayPaymentRepository $strays,
        private SlotDirectory $slots,
        private RuleMatcher $rules,
        private PaymentMatcher $matcher,
    ) {}

    /** @return array{suggestions: list<array<string, mixed>>, source: string, fellBack: bool} */
    public function execute(string $strayId): array
    {
        $stray = $this->strays->find($strayId) ?? throw NotFound::of('el pago', $strayId);
        if ($stray->status() !== StrayStatus::Pending) {
            throw new DomainError('Este pago ya se resolvió');
        }

        return $this->suggest($stray, $this->slots->openCandidates(ListStrayPayments::CANDIDATES));
    }

    /**
     * El mismo camino para la API y para las evals (cuadra:evals-conciliacion).
     *
     * @param  list<SlotCandidate>  $candidates
     * @return array{suggestions: list<array<string, mixed>>, source: string, fellBack: bool}
     */
    public function suggest(StrayPayment $stray, array $candidates): array
    {
        $shortlist = self::shortlist($stray, $candidates, $this->rules);
        $byRules = $this->rules->rank($stray, $shortlist);

        try {
            $ranked = $this->matcher->rank($stray, $shortlist);
        } catch (AgentFailed) {
            return ['suggestions' => self::arrays($byRules), 'source' => 'reglas', 'fellBack' => true];
        }

        $byId = [];
        foreach ($shortlist as $candidate) {
            $byId[$candidate->slotId] = $candidate;
        }
        $suggestions = [];
        foreach ($ranked as $pick) {
            $candidate = $byId[$pick['slotId']] ?? null;
            if ($candidate === null || isset($suggestions[$candidate->slotId]) || count($suggestions) === 3) {
                continue; // Muse no puede inventar cupos ni repetirlos.
            }
            $rules = $this->rules->score($stray, $candidate);
            $reason = trim(mb_substr($pick['reason'], 0, 200));
            $suggestions[$candidate->slotId] = new MatchSuggestion(
                $candidate,
                $rules->score,
                array_values(array_unique($reason === '' ? $rules->reasons : [$reason, ...$rules->reasons])),
                $this->matcher->name() === 'muse' ? 'muse' : 'reglas',
            );
        }

        return ['suggestions' => self::arrays(array_values($suggestions)), 'source' => $this->matcher->name(), 'fellBack' => false];
    }

    /**
     * Lo que ve Muse: primero lo que ya sugieren las reglas, luego lo más cercano en monto.
     *
     * @param  list<SlotCandidate>  $candidates
     * @return list<SlotCandidate>
     */
    public static function shortlist(StrayPayment $stray, array $candidates, RuleMatcher $rules): array
    {
        $scored = array_map(fn (SlotCandidate $c): array => [$c, $rules->score($stray, $c)->score], $candidates);
        usort($scored, fn (array $a, array $b): int => [$b[1], abs($a[0]->remaining->cents - $stray->amount->cents)]
            <=> [$a[1], abs($b[0]->remaining->cents - $stray->amount->cents)]);

        return array_map(fn (array $pair): SlotCandidate => $pair[0], array_slice($scored, 0, self::SHORTLIST));
    }

    /**
     * @param  list<MatchSuggestion>  $suggestions
     * @return list<array<string, mixed>>
     */
    private static function arrays(array $suggestions): array
    {
        return array_map(fn (MatchSuggestion $s): array => $s->toArray(), $suggestions);
    }
}
