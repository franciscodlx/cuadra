import type { PaymentStatus } from '../api';

/** En qué va un cobro, desde el punto de vista de quien paga. */
export type PaymentOutcome = 'waiting' | 'confirmed' | 'partial' | 'refund' | 'expired';

export function outcomeOf(status: PaymentStatus, nowMs: number): PaymentOutcome {
  switch (status.slot.status) {
    case 'paid':
      return 'confirmed';
    case 'overflow':
      return 'refund';
    case 'expired':
      return 'expired';
    case 'partial':
      return 'partial';
    default:
      return Date.parse(status.expiresAt) <= nowMs ? 'expired' : 'waiting';
  }
}
