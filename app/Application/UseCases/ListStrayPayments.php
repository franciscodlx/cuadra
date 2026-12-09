<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Ports\SlotDirectory;
use App\Application\Ports\StrayPaymentRepository;
use App\Application\Reconciliation\MatchSuggestion;
use App\Application\Reconciliation\RuleMatcher;
use App\Application\Reconciliation\StrayView;

/** «Pagos por revisar»: los pendientes con sugerencias por reglas (sin costo) y los resueltos recientes. */
final readonly class ListStrayPayments
{
    public const int CANDIDATES = 1000;

    public function __construct(
        private StrayPaymentRepository $strays,
        private SlotDirectory $slots,
        private RuleMatcher $rules,
    ) {}

    /** @return array{pending: list<array<string, mixed>>, resolved: list<array<string, mixed>>} */
    public function execute(): array
    {
        $pending = $this->strays->pending(50);
        $candidates = $pending === [] ? [] : $this->slots->openCandidates(self::CANDIDATES);

        return [
            'pending' => array_map(fn ($p): array => [
                ...StrayView::of($p),
                'suggestions' => array_map(fn (MatchSuggestion $s): array => $s->toArray(), $this->rules->rank($p, $candidates)),
            ], $pending),
            'resolved' => array_map(fn ($p): array => StrayView::of($p), $this->strays->recentlyResolved(10)),
        ];
    }
}
