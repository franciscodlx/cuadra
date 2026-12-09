<?php

declare(strict_types=1);

namespace App\Infrastructure\Agent;

use App\Application\Ports\PaymentMatcher;
use App\Application\Reconciliation\RuleMatcher;
use App\Domain\StrayPayment;

/** Sin red: el mismo orden que las reglas (pruebas, demo sin internet, AGENT_MODEL=scripted). */
final readonly class ScriptedPaymentMatcher implements PaymentMatcher
{
    public function __construct(private RuleMatcher $rules) {}

    public function name(): string
    {
        return 'scripted';
    }

    public function rank(StrayPayment $payment, array $candidates): array
    {
        return array_map(fn ($s): array => [
            'slotId' => $s->candidate->slotId,
            'reason' => $s->reasons[0] ?? '',
        ], $this->rules->rank($payment, $candidates));
    }
}
