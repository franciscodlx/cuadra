import type { PoolView, SlotView } from '../api';
import { money, plural } from './format';

/**
 * La cuadrícula: el estado de la bolsa en cuadros. Es lo primero que se ve en cada pantalla
 * y se calcula igual en todas (pura, probada). Cada cuadro es una unidad que se puede pagar:
 * una parte de la cuenta, un lugar del taller, una factura, una comida o un tramo de la meta del regalo.
 */
export type CellState = 'paid' | 'partial' | 'held' | 'open' | 'served';

export interface Cell {
  key: string;
  state: CellState;
  /** Inicial o número corto dentro del cuadro (decorativo: el resumen va en texto). */
  mark: string;
}

export interface Grid {
  cells: Cell[];
  /** Resumen en palabras: lo que lee el lector de pantalla y lo que dice la leyenda. */
  summary: string;
  /** 0–1 para la barra de la pantalla de mesa. */
  progress: number;
}

/** Tramos en que se divide la meta del regalo. */
export const GIFT_STEPS = 20;
/** Más cuadros que esto no se leen en un celular; las comidas muestran las más recientes. */
export const MAX_CELLS = 200;

const initial = (label: string) => label.trim().charAt(0).toUpperCase();
const isHeld = (s: SlotView, nowMs: number) =>
  s.status === 'held' && s.heldUntil !== null && Date.parse(s.heldUntil) > nowMs;

function perSlot(pool: PoolView): Grid {
  const slots = pool.slots.filter((s) => s.status !== 'expired' && s.status !== 'overflow');
  const cells = slots.map<Cell>((s) => ({
    key: s.id,
    state: s.status === 'paid' ? 'paid' : s.status === 'partial' ? 'partial' : 'open',
    mark: initial(s.label),
  }));
  const paid = pool.totals.slotsPaid;
  const total = pool.totals.slots;
  const [one, many] = pool.kind === 'invoices' ? ['factura pagada', 'facturas pagadas'] : ['parte pagada', 'partes pagadas'];
  return {
    cells,
    summary: `${paid} de ${plural(total, one, many)}, ${money(pool.totals.paidCents)} cobrados${pool.totals.outstandingCents > 0 ? `, faltan ${money(pool.totals.outstandingCents)}` : ''}.`,
    progress: total === 0 ? 0 : paid / total,
  };
}

function workshop(pool: PoolView, nowMs: number): Grid {
  const capacity = pool.capacity ?? 0;
  const paid = pool.slots.filter((s) => s.status === 'paid').reduce((n, s) => n + s.units, 0);
  const held = pool.slots.filter((s) => isHeld(s, nowMs) || s.status === 'partial').reduce((n, s) => n + s.units, 0);
  const cells = Array.from({ length: Math.min(capacity, MAX_CELLS) }, (_, i): Cell => {
    const state: CellState = i < paid ? 'paid' : i < paid + held ? 'held' : 'open';
    return { key: `seat-${i}`, state, mark: String(i + 1) };
  });
  const free = Math.max(0, capacity - paid - held);
  return {
    cells,
    summary: `${paid} de ${plural(capacity, 'lugar pagado', 'lugares pagados')}, ${plural(held, 'apartado', 'apartados')} y ${plural(free, 'libre', 'libres')}.`,
    progress: capacity === 0 ? 0 : paid / capacity,
  };
}

function gift(pool: PoolView): Grid {
  const goal = pool.goalCents ?? 0;
  const ratio = goal === 0 ? 0 : pool.totals.paidCents / goal;
  const filled = Math.min(GIFT_STEPS, Math.floor(ratio * GIFT_STEPS));
  const cells = Array.from({ length: GIFT_STEPS }, (_, i): Cell => ({
    key: `step-${i}`,
    state: i < filled ? 'paid' : 'open',
    mark: '',
  }));
  const people = pool.totals.slotsPaid;
  return {
    cells,
    summary: `${money(pool.totals.paidCents)} de ${money(goal)} (${Math.floor(Math.min(ratio, 9.99) * 100)} %), ${plural(people, 'persona aportó', 'personas aportaron')}.`,
    progress: Math.min(1, ratio),
  };
}

function meals(pool: PoolView): Grid {
  const cells: Cell[] = [];
  for (const s of pool.slots.filter((x) => x.status === 'paid')) {
    const served = s.units - s.mealsAvailable;
    for (let i = 0; i < s.units; i++) {
      cells.push({ key: `${s.id}-${i}`, state: i < served ? 'served' : 'paid', mark: initial(s.label) });
    }
  }
  const available = pool.totals.mealsAvailable ?? 0;
  const served = pool.totals.mealsServed ?? 0;
  return {
    cells: cells.slice(-MAX_CELLS),
    summary: `${plural(available, 'comida pagada lista', 'comidas pagadas listas')} para servir, ${plural(served, 'servida', 'servidas')}.`,
    progress: available + served === 0 ? 0 : served / (available + served),
  };
}

export function gridOf(pool: PoolView, nowMs: number = Date.now()): Grid {
  switch (pool.kind) {
    case 'workshop':
      return workshop(pool, nowMs);
    case 'gift':
      return gift(pool);
    case 'meals':
      return meals(pool);
    default:
      return perSlot(pool);
  }
}
