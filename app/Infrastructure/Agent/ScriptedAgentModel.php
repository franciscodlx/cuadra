<?php

declare(strict_types=1);

namespace App\Infrastructure\Agent;

use App\Application\Agent\AgentMessage;
use App\Application\Agent\AgentReply;
use App\Application\Agent\PoolTools;
use App\Application\Agent\ToolCall;
use App\Application\Ports\AgentModel;
use App\Domain\Money;

/**
 * Asistente guionado (sin red, determinista): respaldo cuando Muse no responde y modelo de las
 * pruebas y la demo. Lee el pedido con RequestParser y recorre el MISMO ciclo de herramientas que
 * Muse (split_bill → propose_pool, list_pools → pool_status), así las pruebas ejercitan el camino real.
 */
final class ScriptedAgentModel implements AgentModel
{
    private int $calls = 0;

    public function name(): string
    {
        return 'scripted';
    }

    public function respond(string $system, array $messages, array $tools): AgentReply
    {
        $last = $messages[array_key_last($messages)] ?? null;
        $request = implode("\n", array_map(
            fn (AgentMessage $m): string => $m->text,
            array_filter($messages, fn (AgentMessage $m): bool => $m->isUser()),
        ));
        if ($last !== null && $last->isTool()) {
            /** @var array<string, mixed> $result */
            $result = json_decode($last->text, true) ?: [];

            return $this->afterTool((string) $last->toolName, $result, $request);
        }

        return $this->plan($request, $last?->photo !== null);
    }

    private function plan(string $text, bool $photo): AgentReply
    {
        $kind = RequestParser::intent($text);
        if ($kind === null) {
            return new AgentReply($photo
                ? 'Sin conexión con Muse no puedo leer la foto. ¿Me escribes el total y entre quiénes se reparte?'
                : '¿Qué quieres cobrar? Puede ser una cuenta entre varios, un regalo, un taller, facturas o comidas patrocinadas.');
        }
        $title = RequestParser::title($text, $kind);

        switch ($kind) {
            case 'status':
                return $this->call(PoolTools::LIST, ['limit' => 20]);
            case 'split':
                $total = RequestParser::amount($text);
                $people = RequestParser::people($text);
                if ($total === null) {
                    return new AgentReply('¿De cuánto es la cuenta?');
                }
                if (count($people) < 2) {
                    return new AgentReply('¿Entre quiénes se reparte? Escríbeme sus nombres.');
                }

                return $this->call(PoolTools::SPLIT, ['total' => $total, 'people' => $people, 'tip_percent' => RequestParser::tipPercent($text), '_title' => $title]);
            case 'gift':
                $goal = RequestParser::amount($text);

                return $goal === null
                    ? new AgentReply('¿Cuánto quieren juntar para el regalo?')
                    : $this->call(PoolTools::PROPOSE, ['kind' => 'gift', 'title' => $title, 'goal' => $goal]);
            case 'workshop':
                $seats = RequestParser::seats($text);
                $price = RequestParser::amounts($text)[0] ?? null;
                if ($seats === null) {
                    return new AgentReply('¿Cuántos lugares tiene el taller?');
                }
                if ($price === null) {
                    return new AgentReply('¿Cuánto cuesta cada lugar?');
                }

                return $this->call(PoolTools::PROPOSE, array_filter(['kind' => 'workshop', 'title' => $title, 'seats' => $seats, 'price' => $price, 'holdMinutes' => RequestParser::holdMinutes($text)], fn (mixed $v): bool => $v !== null));
            case 'invoices':
                $invoices = RequestParser::invoices($text);

                return $invoices === []
                    ? new AgentReply('Pásame las facturas, una por renglón: folio, cliente y monto.')
                    : $this->call(PoolTools::PROPOSE, ['kind' => 'invoices', 'title' => $title, 'invoices' => $invoices]);
            default:
                $price = RequestParser::amount($text);

                return $price === null
                    ? new AgentReply('¿Cuánto cuesta cada comida?')
                    : $this->call(PoolTools::PROPOSE, ['kind' => 'meals', 'title' => $title, 'price' => $price]);
        }
    }

    /** @param array<string, mixed> $result */
    private function afterTool(string $tool, array $result, string $request): AgentReply
    {
        if (($result['ok'] ?? false) !== true) {
            $errors = is_array($result['errors'] ?? null) ? $result['errors'] : [$result['error'] ?? 'algo no cuadró'];

            return new AgentReply('No pude armarla: '.implode('; ', array_map('strval', $errors)).'. ¿Me ayudas con ese dato?');
        }

        switch ($tool) {
            case PoolTools::SPLIT:
                /** @var list<array{name: string, amount: float}> $shares */
                $shares = $result['shares'];
                $tip = (float) ($result['tip'] ?? 0);

                return $this->call(PoolTools::PROPOSE, [
                    'kind' => 'split',
                    'title' => RequestParser::title($request, 'split'),
                    'total' => $result['total_with_tip'],
                    // Sin propina, partes iguales (el dominio reparte); con propina, la parte exacta de cada quien.
                    'people' => $tip > 0 ? $shares : array_map(fn (array $s): array => ['name' => $s['name']], $shares),
                ]);
            case PoolTools::LIST:
                /** @var list<array{id: string, title: string}> $pools */
                $pools = $result['pools'] ?? [];
                if ($pools === []) {
                    return new AgentReply('Todavía no tienes bolsas. ¿Armamos una?');
                }

                return $this->call(PoolTools::STATUS, ['pool_id' => self::bestMatch($pools, $request)['id']]);
            case PoolTools::STATUS:
                $pending = array_map(fn (array $p): string => (string) $p['name'], is_array($result['not_paid_yet'] ?? null) ? $result['not_paid_yet'] : []);
                $text = sprintf('En «%s» llevan %s y faltan %s.', (string) $result['title'], self::money($result['paid']), self::money($result['outstanding']));
                if ($pending !== []) {
                    $text .= ' No han pagado: '.implode(', ', array_slice($pending, 0, 10)).(count($pending) > 10 ? ' y '.(count($pending) - 10).' más' : '').'.';
                }

                return new AgentReply($text);
            case PoolTools::PROPOSE:
                /** @var list<array{name: string, amount: float}> $slots */
                $slots = $result['slots'] ?? [];
                $detail = match ($result['kind'] ?? '') {
                    'split' => count($slots).' partes: '.implode(', ', array_map(fn (array $s): string => $s['name'].' '.self::money($s['amount']), array_slice($slots, 0, 6))),
                    'invoices' => count($slots).' facturas con su propia liga',
                    default => 'lista para compartir',
                };

                return new AgentReply("Listo, te propongo la bolsa ({$detail}). Revísala y ábrela cuando quieras; no se cobra nada hasta entonces.");
        }

        return new AgentReply('Listo.');
    }

    /**
     * @param  list<array{id: string, title: string}>  $pools
     * @return array{id: string, title: string}
     */
    private static function bestMatch(array $pools, string $request): array
    {
        $words = array_filter(preg_split('/[^\p{L}\d]+/u', mb_strtolower($request)) ?: [], fn (string $w): bool => mb_strlen($w) > 3);
        $best = $pools[0];
        $score = 0;
        foreach ($pools as $pool) {
            $hits = count(array_intersect($words, preg_split('/[^\p{L}\d]+/u', mb_strtolower($pool['title'])) ?: []));
            if ($hits > $score) {
                [$best, $score] = [$pool, $hits];
            }
        }

        return $best;
    }

    private static function money(mixed $pesos): string
    {
        return Money::fromPesos(is_numeric($pesos) ? $pesos : 0)->format();
    }

    /** @param array<string, mixed> $arguments */
    private function call(string $tool, array $arguments): AgentReply
    {
        unset($arguments['_title']);

        return new AgentReply('', [new ToolCall('scripted-'.(++$this->calls), $tool, $arguments)]);
    }
}
