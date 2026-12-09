import { describe, expect, it } from 'vitest';
import type { PoolView, SlotView } from '../api';
import { GIFT_STEPS, gridOf } from './grid';

const NOW = Date.parse('2026-12-08T10:00:00Z');

const slot = (over: Partial<SlotView>): SlotView => ({
  id: Math.random().toString(36).slice(2),
  label: 'Ana',
  note: null,
  units: 1,
  status: 'pending',
  dueCents: 10000,
  paidCents: 0,
  remainingCents: 10000,
  reference: '1234567',
  heldUntil: null,
  paidAt: null,
  mealsAvailable: 0,
  refundCents: 0,
  refundedAt: null,
  ...over,
});

const pool = (over: Partial<PoolView>): PoolView => ({
  id: 'p1',
  kind: 'split',
  kindLabel: '',
  title: 'Cena',
  description: null,
  dedication: null,
  status: 'open',
  goalCents: null,
  capacity: null,
  unitPriceCents: null,
  holdSeconds: null,
  totals: {
    paidCents: 0,
    outstandingCents: 0,
    slotsPaid: 0,
    slots: 0,
    seatsAvailable: null,
    seatsPaid: null,
    mealsAvailable: null,
    mealsServed: null,
    refundsPending: 0,
  },
  slots: [],
  createdAt: '2026-12-08T09:00:00Z',
  completedAt: null,
  lastSequence: 0,
  ...over,
});

describe('cuadrícula', () => {
  it('cuenta entre varios: un cuadro por persona con su inicial', () => {
    const g = gridOf(
      pool({
        slots: [slot({ label: 'ana', status: 'paid' }), slot({ label: 'Beto' }), slot({ label: 'Caro', status: 'partial' })],
        totals: { ...pool({}).totals, slotsPaid: 1, slots: 3, paidCents: 15000, outstandingCents: 15000 },
      }),
    );
    expect(g.cells.map((c) => [c.mark, c.state])).toEqual([
      ['A', 'paid'],
      ['B', 'open'],
      ['C', 'partial'],
    ]);
    expect(g.summary).toBe('1 de 3 partes pagadas, $150 cobrados, faltan $150.');
    expect(g.progress).toBeCloseTo(1 / 3);
  });

  it('taller: pagados primero, luego apartados vigentes; un apartado vencido vuelve a estar libre', () => {
    const g = gridOf(
      pool({
        kind: 'workshop',
        capacity: 5,
        slots: [
          slot({ status: 'paid', units: 2 }),
          slot({ status: 'held', heldUntil: '2026-12-08T10:05:00Z' }),
          slot({ status: 'held', heldUntil: '2026-12-08T09:59:00Z' }),
          slot({ status: 'overflow' }),
        ],
      }),
      NOW,
    );
    expect(g.cells.map((c) => c.state)).toEqual(['paid', 'paid', 'held', 'open', 'open']);
    expect(g.summary).toBe('2 de 5 lugares pagados, 1 apartado y 2 libres.');
  });

  it('regalo: tramos de la meta, sin pasarse aunque aporten de más', () => {
    const base = pool({ kind: 'gift', goalCents: 100000 });
    const half = gridOf({ ...base, totals: { ...base.totals, paidCents: 50000, slotsPaid: 2 } });
    expect(half.cells.filter((c) => c.state === 'paid')).toHaveLength(GIFT_STEPS / 2);
    expect(half.summary).toBe('$500 de $1,000 (50 %), 2 personas aportaron.');
    const over = gridOf({ ...base, totals: { ...base.totals, paidCents: 130000, slotsPaid: 1 } });
    expect(over.cells.every((c) => c.state === 'paid')).toBe(true);
    expect(over.progress).toBe(1);
  });

  it('comidas: cada comida pagada es un cuadro; las servidas se marcan', () => {
    const g = gridOf(
      pool({
        kind: 'meals',
        slots: [slot({ label: 'Lupita', status: 'paid', units: 3, mealsAvailable: 1 })],
        totals: { ...pool({}).totals, mealsAvailable: 1, mealsServed: 2 },
      }),
    );
    expect(g.cells.map((c) => c.state)).toEqual(['served', 'served', 'paid']);
    expect(g.summary).toBe('1 comida pagada lista para servir, 2 servidas.');
  });

  it('facturas: habla de facturas', () => {
    const g = gridOf(
      pool({
        kind: 'invoices',
        slots: [slot({ status: 'paid' })],
        totals: { ...pool({}).totals, slotsPaid: 1, slots: 1, paidCents: 10000 },
      }),
    );
    expect(g.summary).toBe('1 de 1 factura pagada, $100 cobrados.');
  });
});
