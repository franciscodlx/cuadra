import { describe, expect, it } from 'vitest';
import type { PaymentStatus, SlotStatus } from '../api';
import { outcomeOf } from './payment';

const NOW = Date.parse('2026-12-08T10:00:00Z');
const status = (slot: SlotStatus, expiresAt = '2026-12-08T10:10:00Z'): PaymentStatus => ({
  paymentRequestId: 'r',
  poolId: 'p',
  channel: 'CODI_QR',
  amountCents: 100,
  expiresAt,
  slot: { id: 's', label: 'Ana', status: slot, paidCents: 0, remainingCents: 100 },
});

describe('outcomeOf', () => {
  it('el cupo manda: pagado, por devolver, abonado o vencido', () => {
    expect(outcomeOf(status('paid'), NOW)).toBe('confirmed');
    expect(outcomeOf(status('overflow'), NOW)).toBe('refund');
    expect(outcomeOf(status('partial'), NOW)).toBe('partial');
    expect(outcomeOf(status('expired'), NOW)).toBe('expired');
  });

  it('sigue esperando mientras el cobro esté vigente', () => {
    expect(outcomeOf(status('held'), NOW)).toBe('waiting');
    expect(outcomeOf(status('pending', '2026-12-08T09:59:00Z'), NOW)).toBe('expired');
  });
});
