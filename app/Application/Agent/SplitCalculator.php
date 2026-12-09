<?php

declare(strict_types=1);

namespace App\Application\Agent;

use App\Domain\Money;

/**
 * Aritmética exacta para el agente (los modelos se equivocan sumando): reparte un total, con
 * propina opcional y partes fijas, en centavos que suman exactamente el total.
 */
final class SplitCalculator
{
    /**
     * @param  list<string>  $names
     * @param  array<string, Money>  $fixed  nombre → parte fija (sin propina)
     * @return array{shares: list<array{name: string, amount: Money}>, total: Money, tip: Money}
     */
    public static function split(Money $total, array $names, float $tipPercent = 0, array $fixed = []): array
    {
        $names = array_values(array_unique(array_filter(array_map('trim', $names), fn (string $n): bool => $n !== '')));
        foreach (array_keys($fixed) as $name) {
            if (! in_array($name, $names, true)) {
                $names[] = $name;
            }
        }
        if (count($names) < 2 || count($names) > 50) {
            throw new \InvalidArgumentException('Se reparte entre 2 y 50 personas');
        }
        if ($tipPercent < 0 || $tipPercent > 50) {
            throw new \InvalidArgumentException('La propina va de 0 % a 50 %');
        }
        $fixedTotal = Money::sum(array_values($fixed));
        $open = array_values(array_filter($names, fn (string $n): bool => ! isset($fixed[$n])));
        if ($fixedTotal->greaterThan($total) || ($open === [] && ! $fixedTotal->equals($total))) {
            throw new \InvalidArgumentException('Las partes fijas no cuadran con el total');
        }
        $equal = $open === [] ? [] : array_combine($open, $total->minusOrZero($fixedTotal)->allocate(count($open)));
        $base = [];
        foreach ($names as $name) {
            $base[$name] = $fixed[$name] ?? $equal[$name];
        }

        // Propina proporcional a cada parte, por residuo mayor: la suma cuadra al centavo.
        $tip = Money::cents((int) round($total->cents * $tipPercent / 100));
        $exact = [];
        foreach ($base as $name => $amount) {
            $exact[$name] = $total->cents === 0 ? 0 : $tip->cents * $amount->cents / $total->cents;
        }
        $tips = array_map(fn (float|int $v): int => (int) floor($v), $exact);
        $left = $tip->cents - array_sum($tips);
        $order = array_keys($exact);
        usort($order, fn (string $a, string $b): int => ($exact[$b] - floor($exact[$b])) <=> ($exact[$a] - floor($exact[$a])));
        foreach (array_slice($order, 0, $left) as $name) {
            $tips[$name]++;
        }

        $shares = [];
        foreach ($base as $name => $amount) {
            $shares[] = ['name' => $name, 'amount' => $amount->plus(Money::cents($tips[$name]))];
        }

        return ['shares' => $shares, 'total' => $total->plus($tip), 'tip' => $tip];
    }
}
