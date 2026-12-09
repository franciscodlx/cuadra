<?php

declare(strict_types=1);

namespace App\Application\Agent;

use App\Application\Errors\NotFound;
use App\Application\Ports\PoolRepository;
use App\Application\UseCases\GetPoolView;
use App\Application\UseCases\OpenPool;
use App\Domain\DomainError;
use App\Domain\Money;
use App\Domain\Slot;

/**
 * Las herramientas del agente. Todas son de LECTURA o de CÁLCULO: ninguna crea, cierra ni cobra
 * (ADR 0008). `propose_pool` arma la bolsa con las reglas del dominio (OpenPool::preview) y la
 * devuelve como propuesta; la persona la confirma con el mismo botón que usa el formulario.
 */
final readonly class PoolTools
{
    public const string SPLIT = 'split_bill';

    public const string LIST = 'list_pools';

    public const string STATUS = 'pool_status';

    public const string PROPOSE = 'propose_pool';

    public function __construct(
        private PoolRepository $pools,
        private GetPoolView $view,
        private OpenPool $open,
    ) {}

    /** @return list<ToolSpec> */
    public function specs(): array
    {
        $money = ['type' => 'number', 'description' => 'Pesos mexicanos, p. ej. 1250.50'];

        return [
            new ToolSpec(self::SPLIT, 'Reparte un total entre personas con aritmética exacta (centavos que suman el total). Úsala siempre en vez de sumar o dividir tú.', [
                'type' => 'object',
                'properties' => [
                    'total' => [...$money, 'description' => 'Total de la cuenta SIN propina, en pesos'],
                    'people' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Nombres de quienes pagan'],
                    'tip_percent' => ['type' => 'number', 'description' => 'Propina en %, 0 si no hay o ya viene incluida en el total'],
                    'fixed' => [
                        'type' => 'array',
                        'description' => 'Personas que pagan un monto fijo (sin propina); el resto se reparte igual',
                        'items' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string'], 'amount' => $money], 'required' => ['name', 'amount']],
                    ],
                ],
                'required' => ['total', 'people'],
            ]),
            new ToolSpec(self::LIST, 'Lista las bolsas más recientes (id, tipo, título, estado). Úsala para encontrar una bolsa por su nombre.', [
                'type' => 'object',
                'properties' => ['limit' => ['type' => 'integer', 'description' => 'Cuántas, de 1 a 20']],
            ]),
            new ToolSpec(self::STATUS, 'Estado de una bolsa: cuánto se ha cobrado, cuánto falta, quién no ha pagado y si hay pagos por devolver.', [
                'type' => 'object',
                'properties' => ['pool_id' => ['type' => 'string']],
                'required' => ['pool_id'],
            ]),
            new ToolSpec(self::PROPOSE, 'Valida una bolsa con las reglas de Cuadra y la deja como PROPUESTA para que quien organiza la confirme. No crea ni cobra nada. Si regresa errores, corrígelos y vuelve a llamarla.', [
                'type' => 'object',
                'properties' => [
                    'kind' => ['type' => 'string', 'enum' => ['split', 'gift', 'workshop', 'invoices', 'meals'], 'description' => 'split: cuenta entre varias personas · gift: regalo colectivo con meta · workshop: taller con lugares pagados · invoices: facturas por cobrar · meals: comidas patrocinadas'],
                    'title' => ['type' => 'string', 'description' => 'Nombre corto (máx. 80), lo ven todos y aparece en el cobro'],
                    'description' => ['type' => 'string', 'description' => 'Opcional, máx. 500'],
                    'total' => [...$money, 'description' => 'split: total a cobrar (con propina si la hay)'],
                    'people' => [
                        'type' => 'array',
                        'description' => 'split: de 2 a 50 personas. amount solo si alguien paga un monto distinto; sin amount se reparte igual',
                        'items' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string'], 'amount' => $money], 'required' => ['name']],
                    ],
                    'goal' => [...$money, 'description' => 'gift: meta a juntar'],
                    'seats' => ['type' => 'integer', 'description' => 'workshop: lugares (1 a 200)'],
                    'price' => [...$money, 'description' => 'workshop: precio por lugar · meals: precio de una comida'],
                    'holdMinutes' => ['type' => 'integer', 'description' => 'workshop: minutos que se aparta un lugar mientras pagan (1 a 60, normalmente 10)'],
                    'invoices' => [
                        'type' => 'array',
                        'description' => 'invoices: de 1 a 200 facturas',
                        'items' => ['type' => 'object', 'properties' => ['folio' => ['type' => 'string'], 'customer' => ['type' => 'string'], 'amount' => $money], 'required' => ['folio', 'amount']],
                    ],
                ],
                'required' => ['kind', 'title'],
            ]),
        ];
    }

    public function run(ToolCall $call): ToolOutcome
    {
        try {
            return match ($call->name) {
                self::SPLIT => $this->split($call->arguments),
                self::LIST => $this->list($call->arguments),
                self::STATUS => $this->status($call->arguments),
                self::PROPOSE => $this->propose($call->arguments),
                default => new ToolOutcome(false, ['error' => "No existe la herramienta {$call->name}"], 'Pidió una herramienta que no existe'),
            };
        } catch (\InvalidArgumentException|DomainError $e) {
            return new ToolOutcome(false, ['error' => $e->getMessage()], 'Un cálculo no cuadró y lo corrigió');
        }
    }

    /** @param array<string, mixed> $args */
    private function split(array $args): ToolOutcome
    {
        $total = PoolDraft::pesos($args['total'] ?? null);
        if ($total === null || $total <= 0 || $total > 1_000_000) {
            throw new \InvalidArgumentException('total debe ser un monto en pesos mayor a 0');
        }
        $names = array_values(array_filter(is_array($args['people'] ?? null) ? $args['people'] : [], 'is_string'));
        $fixed = [];
        foreach (is_array($args['fixed'] ?? null) ? $args['fixed'] : [] as $f) {
            $amount = is_array($f) ? PoolDraft::pesos($f['amount'] ?? null) : null;
            if (is_array($f) && is_string($f['name'] ?? null) && $amount !== null && $amount > 0) {
                $fixed[trim($f['name'])] = Money::fromPesos(round($amount, 2));
            }
        }
        $tip = PoolDraft::pesos($args['tip_percent'] ?? 0) ?? 0.0;
        $r = SplitCalculator::split(Money::fromPesos(round($total, 2)), $names, $tip, $fixed);

        return new ToolOutcome(true, [
            'total_with_tip' => $r['total']->toPesos(),
            'tip' => $r['tip']->toPesos(),
            'shares' => array_map(fn (array $s): array => ['name' => $s['name'], 'amount' => $s['amount']->toPesos()], $r['shares']),
        ], 'Calculó las partes de '.count($r['shares']).' personas ('.$r['total']->format().')');
    }

    /** @param array<string, mixed> $args */
    private function list(array $args): ToolOutcome
    {
        $limit = is_int($args['limit'] ?? null) ? max(1, min(20, $args['limit'])) : 10;
        $pools = $this->pools->recent($limit);

        return new ToolOutcome(true, ['pools' => $pools], 'Revisó tus bolsas recientes');
    }

    /** @param array<string, mixed> $args */
    private function status(array $args): ToolOutcome
    {
        $id = is_string($args['pool_id'] ?? null) ? $args['pool_id'] : '';
        try {
            $v = $this->view->execute($id, organizer: true);
        } catch (NotFound) {
            return new ToolOutcome(false, ['error' => 'No existe esa bolsa. Usa list_pools para ver los id.'], 'Buscó una bolsa que no existe');
        }
        /** @var array{paidCents: int, outstandingCents: int, slotsPaid: int, slots: int, refundsPending: int, seatsAvailable: ?int, mealsAvailable: ?int} $t */
        $t = $v['totals'];
        /** @var list<array{label: string, status: string, remainingCents: int}> $slots */
        $slots = $v['slots'];
        $pending = array_values(array_map(
            fn (array $s): array => ['name' => $s['label'], 'owes' => Money::cents($s['remainingCents'])->toPesos()],
            array_filter($slots, fn (array $s): bool => in_array($s['status'], ['pending', 'held', 'partial'], true)),
        ));

        return new ToolOutcome(true, array_filter([
            'title' => $v['title'],
            'kind' => $v['kind'],
            'status' => $v['status'],
            'paid' => Money::cents($t['paidCents'])->toPesos(),
            'outstanding' => Money::cents($t['outstandingCents'])->toPesos(),
            'slots_paid' => $t['slotsPaid'],
            'slots' => $t['slots'],
            'goal' => is_int($v['goalCents']) ? Money::cents($v['goalCents'])->toPesos() : null,
            'seats_available' => $t['seatsAvailable'],
            'meals_available' => $t['mealsAvailable'],
            'refunds_pending' => $t['refundsPending'],
            'not_paid_yet' => array_slice($pending, 0, 50),
        ], fn (mixed $x): bool => $x !== null), 'Consultó «'.(is_string($v['title']) ? $v['title'] : '').'»');
    }

    /** @param array<string, mixed> $args */
    private function propose(array $args): ToolOutcome
    {
        $draft = PoolDraft::check($args);
        if ($draft->command === null) {
            return new ToolOutcome(false, ['errors' => $draft->errors], 'La propuesta tenía datos incompletos y la corrigió');
        }
        try {
            $pool = $this->open->preview($draft->command);
        } catch (DomainError $e) {
            return new ToolOutcome(false, ['errors' => [$e->getMessage()]], 'La propuesta no cuadraba y la corrigió');
        }
        $preview = array_map(fn (Slot $s): array => ['name' => $s->label, 'amount' => $s->amountDue->toPesos()], $pool->slots());

        return new ToolOutcome(true, [
            'message' => 'Propuesta lista. Quien organiza debe revisarla y confirmarla; tú no puedes abrirla.',
            'kind' => $pool->kind->value,
            'slots' => array_slice($preview, 0, 60),
        ], 'Validó la propuesta con las reglas de Cuadra', [
            ...$draft->proposal,
            ...($preview === [] ? [] : ['preview' => $preview]),
        ]);
    }
}
