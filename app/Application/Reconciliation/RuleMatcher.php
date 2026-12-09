<?php

declare(strict_types=1);

namespace App\Application\Reconciliation;

use App\Domain\PoolKind;
use App\Domain\StrayPayment;

/**
 * Sugerencias deterministas para un pago sin dueño (ADR 0010): referencia de 7 dígitos, folio o número en
 * el concepto, nombre del cliente o de la persona, y monto. Cada punto trae su razón en palabras.
 * Sin red y sin costo: es lo primero que ve quien organiza y el respaldo si Muse falla.
 */
final class RuleMatcher
{
    public const int MIN_SCORE = 25;

    /** Palabras que no identifican a nadie. */
    private const array STOPWORDS = ['pago', 'pagos', 'factura', 'fact', 'folio', 'abono', 'de', 'del', 'la', 'las', 'los', 'el',
        'para', 'por', 'con', 'sin', 'cv', 'sa', 'rl', 'sapi', 'sab', 'mexico', 'comida', 'cena', 'taller', 'regalo', 'transferencia', 'spei', 'codi'];

    /**
     * @param  list<SlotCandidate>  $candidates
     * @return list<MatchSuggestion> Las mejores primero, solo las que superan el mínimo.
     */
    public function rank(StrayPayment $payment, array $candidates, int $limit = 3): array
    {
        $scored = [];
        foreach ($candidates as $candidate) {
            $suggestion = $this->score($payment, $candidate);
            if ($suggestion->score >= self::MIN_SCORE) {
                $scored[] = $suggestion;
            }
        }
        usort($scored, fn (MatchSuggestion $a, MatchSuggestion $b): int => [$b->score, self::gap($payment, $a)] <=> [$a->score, self::gap($payment, $b)]);

        return array_slice($scored, 0, $limit);
    }

    /**
     * El único caso que se aplica sin preguntar: la referencia identifica a UN cupo abierto y el pago no
     * excede lo que falta. Cualquier duda → la decide quien organiza.
     *
     * @param  list<SlotCandidate>  $candidates
     */
    public function certainByReference(StrayPayment $payment, array $candidates): ?SlotCandidate
    {
        if ($payment->numRef === null) {
            return null;
        }
        $same = array_values(array_filter($candidates, fn (SlotCandidate $c): bool => $c->reference === $payment->numRef));
        if (count($same) !== 1 || $payment->amount->greaterThan($same[0]->remaining)) {
            return null;
        }

        return $same[0];
    }

    public function score(StrayPayment $payment, SlotCandidate $candidate): MatchSuggestion
    {
        $score = 0;
        $reasons = [];
        $concept = self::normalize($payment->concept ?? '');
        $words = $concept === '' ? [] : explode(' ', $concept);
        $pieces = self::pieces($words);

        if ($payment->numRef !== null && $payment->numRef === $candidate->reference) {
            $score += 60;
            $reasons[] = "La referencia {$candidate->reference} es la de este cupo";
        }

        if ($candidate->poolKind === PoolKind::Invoices && $concept !== '') {
            $folio = str_replace(' ', '', self::normalize($candidate->label));
            $digits = (string) preg_replace('/\D+/', '', $candidate->label);
            if (strlen($folio) >= 2 && isset($pieces[$folio])) {
                $score += 40;
                $reasons[] = "El concepto menciona el folio {$candidate->label}";
            } elseif (strlen($digits) >= 3 && in_array(ltrim($digits, '0'), array_map(fn (string $w): string => ltrim((string) preg_replace('/\D+/', '', $w), '0'), $words), true)) {
                $score += 25;
                $reasons[] = "El concepto menciona el número {$digits} de la factura {$candidate->label}";
            }
        }

        $who = $candidate->poolKind === PoolKind::Invoices ? $candidate->note : $candidate->label;
        if ($who !== null && $words !== []) {
            $nameWords = array_values(array_filter(
                explode(' ', self::normalize($who)),
                fn (string $w): bool => mb_strlen($w) >= 4 && ! in_array($w, self::STOPWORDS, true),
            ));
            $hits = array_values(array_intersect($nameWords, $words));
            if ($hits !== []) {
                $score += min(30, 15 * count(array_unique($hits)));
                $reasons[] = "El concepto menciona a «{$who}»";
            }
        }

        $remaining = $candidate->remaining;
        if ($payment->amount->equals($remaining)) {
            $score += 30;
            $reasons[] = "El monto es justo lo que falta ({$remaining->format()})";
        } elseif ($payment->amount->lessThan($remaining)) {
            $score += 5;
            $reasons[] = "Cubre una parte de lo que falta ({$remaining->format()}): sería un abono";
        } else {
            $score -= 15;
            $reasons[] = "Es más de lo que falta ({$remaining->format()}): sobraría dinero";
        }

        return new MatchSuggestion($candidate, $score, $reasons, 'reglas');
    }

    /** Minúsculas, sin acentos y solo letras y números separados por un espacio. */
    public static function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        $text = strtr($text, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        $text = (string) preg_replace('/[^a-z0-9]+/', ' ', $text);

        return trim($text);
    }

    /**
     * Palabras sueltas y pegadas de a 2 y 3: «F-101», «F 101» y «F101» dan la pieza «f101», pero «F-1010» no
     * da «f101» (sin falsos positivos por prefijos).
     *
     * @param  list<string>  $words
     * @return array<string, true>
     */
    private static function pieces(array $words): array
    {
        $pieces = [];
        $n = count($words);
        for ($i = 0; $i < $n; $i++) {
            $joined = '';
            for ($j = $i; $j < min($n, $i + 3); $j++) {
                $joined .= $words[$j];
                $pieces[$joined] = true;
            }
        }

        return $pieces;
    }

    private static function gap(StrayPayment $payment, MatchSuggestion $s): int
    {
        return abs($s->candidate->remaining->cents - $payment->amount->cents);
    }
}
