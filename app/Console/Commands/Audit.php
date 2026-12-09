<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\PoolKind;
use App\Domain\SlotStatus;
use App\Domain\StrayStatus;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;

/**
 * Auditoría de consistencia (ADR 0002 y 0010 en números): directo contra la base, sin pasar por el dominio,
 * para que un error del dominio no se audite a sí mismo. Se corre después de una prueba de carga o de la
 * demo. Solo imprime conteos, nunca datos de personas.
 */
final class Audit extends Command
{
    protected $signature = 'cuadra:audit {--json : salida JSON}';

    protected $description = 'Verifica banco ↔ libro ↔ cupos: ningún cargo perdido ni contado dos veces, ningún lugar de más';

    public function handle(ConnectionInterface $db): int
    {
        $charges = $db->table('charges')->count();
        $collected = (int) $db->table('charges')->sum('amount_cents');

        // 1. Por bolsa: lo que dijo el banco = lo que tienen los cupos.
        $ledger = $db->table('charges')->selectRaw('pool_id, sum(amount_cents) as n')->groupBy('pool_id')->pluck('n', 'pool_id');
        $slots = $db->table('slots')->selectRaw('pool_id, sum(paid_cents) as n')->groupBy('pool_id')->pluck('n', 'pool_id');
        $unbalanced = 0;
        foreach ($slots->keys()->merge($ledger->keys())->unique() as $poolId) {
            $unbalanced += (int) ($ledger[$poolId] ?? 0) === (int) ($slots[$poolId] ?? 0) ? 0 : 1;
        }

        // 2. Cada cargo apunta a un cupo de su bolsa.
        $orphanCharges = $db->table('charges')
            ->leftJoin('slots', fn ($j) => $j->on('slots.id', '=', 'charges.slot_id')->on('slots.pool_id', '=', 'charges.pool_id'))
            ->whereNull('slots.id')->count();

        // 3. Taller: nunca más lugares pagados que la capacidad.
        $oversold = $db->table($db->table('slots')
            ->join('pools', 'pools.id', '=', 'slots.pool_id')
            ->where('pools.kind', PoolKind::Workshop->value)
            ->where('slots.status', SlotStatus::Paid->value)
            ->groupBy('pools.id', 'pools.capacity')
            ->havingRaw('sum(slots.units) > pools.capacity')
            ->select('pools.id'), 'sobrevendidos')->count();

        // 4. El estado de cada cupo coincide con su dinero.
        $badStatus = $db->table('slots')->where(fn ($q) => $q
            ->where(fn ($q) => $q->where('status', SlotStatus::Paid->value)->whereColumn('paid_cents', '<', 'amount_due_cents'))
            ->orWhere(fn ($q) => $q->where('status', SlotStatus::Partial->value)->where(fn ($q) => $q->where('paid_cents', 0)->orWhereColumn('paid_cents', '>=', 'amount_due_cents')))
            ->orWhere(fn ($q) => $q->whereIn('status', [SlotStatus::Pending->value, SlotStatus::Held->value, SlotStatus::Expired->value])->where('paid_cents', '>', 0)),
        )->count();

        // 5. Pagos sin dueño: asignado ⇔ está en el libro.
        $strays = $db->table('stray_payments')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n): int => (int) $n)->all();
        $assignedMissing = $db->table('stray_payments')->where('status', StrayStatus::Assigned->value)
            ->leftJoin('charges', 'charges.transaction_id', '=', 'stray_payments.id')->whereNull('charges.transaction_id')->count();
        $unassignedApplied = $db->table('stray_payments')->where('status', '!=', StrayStatus::Assigned->value)
            ->join('charges', 'charges.transaction_id', '=', 'stray_payments.id')->count();

        // 6. Simulador: cada pago del «banco» está en el libro o en «Pagos por revisar» (ninguno perdido).
        $simPayments = $db->table('sim_transactions')->count();
        $simLost = $db->table('sim_transactions')
            ->leftJoin('charges', 'charges.transaction_id', '=', 'sim_transactions.id')
            ->leftJoin('stray_payments', 'stray_payments.id', '=', 'sim_transactions.id')
            ->whereNull('charges.transaction_id')->whereNull('stray_payments.id')->count();

        $outcomes = $db->table('webhook_deliveries')->selectRaw('outcome, count(*) as n')->groupBy('outcome')->pluck('n', 'outcome')->map(fn ($n): int => (int) $n)->all();
        $repeats = (int) $db->table('webhook_deliveries')->sum('repeats');

        $checks = [
            'cada bolsa cuadra: Σ libro de cargos = Σ pagado en sus cupos' => $unbalanced === 0,
            'cada cargo apunta a un cupo de su bolsa' => $orphanCharges === 0,
            'ningún taller vendió más lugares que su capacidad' => $oversold === 0,
            'el estado de cada cupo coincide con su dinero' => $badStatus === 0,
            'cada pago sin dueño asignado está en el libro, y ninguno sin asignar' => $assignedMissing === 0 && $unassignedApplied === 0,
            'cada pago del simulador está en el libro o por revisar (ninguno perdido)' => $simLost === 0,
        ];
        $report = [
            'bolsas' => $db->table('pools')->count(),
            'cargos' => $charges,
            'cobrado_centavos' => $collected,
            'bolsas_descuadradas' => $unbalanced,
            'cargos_huerfanos' => $orphanCharges,
            'talleres_sobrevendidos' => $oversold,
            'cupos_inconsistentes' => $badStatus,
            'por_devolver' => $db->table('slots')->where(fn ($q) => $q->where('status', SlotStatus::Overflow->value)->orWhereColumn('paid_cents', '>', 'amount_due_cents'))->whereNull('refunded_at')->count(),
            'pagos_sin_dueno' => $strays,
            'pagos_simulador' => $simPayments,
            'pagos_perdidos' => $simLost,
            'webhooks' => $outcomes,
            'avisos_repetidos_bloqueados' => $repeats,
            'ok' => ! in_array(false, $checks, true),
        ];

        if ($this->option('json')) {
            $this->line((string) json_encode($report, JSON_UNESCAPED_UNICODE));
        } else {
            $this->table(['dato', 'valor'], collect($report)->except('ok')->map(fn ($v, $k): array => [$k, is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : $v])->values()->all());
            foreach ($checks as $label => $ok) {
                $this->line(($ok ? '  ✓ ' : '  ✗ ').$label);
            }
        }

        return $report['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
