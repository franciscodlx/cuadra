import { describe, expect, it } from 'vitest';
import type { PoolEvent } from '../api';
import { describeEvent } from './events';

const ev = (type: string, payload: Record<string, unknown> = {}): PoolEvent => ({
  sequence: 1,
  type,
  payload,
  occurredAt: '2026-12-08T10:00:00Z',
});

describe('describeEvent', () => {
  it('anuncia pagos completos y abonos, no los cobros abiertos', () => {
    expect(describeEvent(ev('SlotPaid', { label: 'Ana', units: 1 }))).toBe('Ana ya pagó.');
    expect(describeEvent(ev('SlotPaid', { label: 'Beto', units: 2 }))).toBe('Beto pagó 2 lugares.');
    expect(describeEvent(ev('PaymentReceived', { label: 'Caro', status: 'partial', amountCents: 5000 }))).toBe(
      'Caro abonó $50.',
    );
    expect(describeEvent(ev('PaymentReceived', { label: 'Caro', status: 'paid' }))).toBeNull();
    expect(describeEvent(ev('SlotOpened', { label: 'Dani' }))).toBeNull();
    expect(describeEvent(ev('RefundSettled', { label: 'Tere', amountCents: 35000 }))).toBe('Se devolvió $350 a Tere.');
  });

  it('dice qué hacer cuando hay que devolver', () => {
    expect(describeEvent(ev('RefundNeeded', { label: 'Eva' }))).toBe('Eva pagó cuando ya no había lugar: queda por devolver.');
  });

  it('celebra al completar y nombra a quien invitó la comida', () => {
    expect(describeEvent(ev('PoolCompleted'))).toBe('¡Cuadró! La bolsa está completa.');
    expect(describeEvent(ev('MealServed', { sponsor: 'Lupita' }))).toBe('Se sirvió una comida que invitó Lupita.');
  });
});
