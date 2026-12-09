import { describe, expect, it } from 'vitest';
import type { PaymentStatus, SlotStatus } from '../api';
import { channelsFor, defaultChannel, isCodiOff, outcomeOf } from './payment';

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

describe('canales sin CoDi (ADR 0012)', () => {
  it('con CoDi ofrece los tres y marca el aviso al celular', () => {
    expect(channelsFor(true)).toEqual(['push', 'qr', 'link']);
    expect(defaultChannel(true)).toBe('push');
  });

  it('sin CoDi solo la tarjeta, ya marcada', () => {
    expect(channelsFor(false)).toEqual(['link']);
    expect(defaultChannel(false)).toBe('link');
  });

  it('reconoce el aviso del servidor de que la cuenta aún no tiene CoDi', () => {
    expect(isCodiOff({ type: 'CODI_NOT_ENABLED' })).toBe(true);
    expect(isCodiOff({ type: 'PROVIDER_REJECTED' })).toBe(false);
    expect(isCodiOff(new Error('x'))).toBe(false);
    expect(isCodiOff(null)).toBe(false);
  });
});
