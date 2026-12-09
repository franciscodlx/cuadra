<?php

declare(strict_types=1);

namespace App\Application\Reconciliation;

/** Una sugerencia para quien organiza: a qué cupo podría pertenecer un pago y por qué. */
final readonly class MatchSuggestion
{
    /** @param list<string> $reasons */
    public function __construct(
        public SlotCandidate $candidate,
        public int $score,
        public array $reasons,
        /** reglas | muse */
        public string $source,
    ) {}

    public function confidence(): string
    {
        return match (true) {
            $this->score >= 70 => 'alta',
            $this->score >= 40 => 'media',
            default => 'baja',
        };
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            ...$this->candidate->toArray(),
            'score' => $this->score,
            'confidence' => $this->confidence(),
            'reasons' => $this->reasons,
            'source' => $this->source,
        ];
    }
}
