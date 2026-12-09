import type { Channel, PaymentStatus } from '../api';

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

/** Canales que se ofrecen: sin CoDi activo en la cuenta, solo la tarjeta (ADR 0012). */
export function channelsFor(codi: boolean): Channel[] {
  return codi ? ['push', 'qr', 'link'] : ['link'];
}

/** El que viene marcado: el aviso al celular si hay CoDi; si no, la tarjeta. */
export function defaultChannel(codi: boolean): Channel {
  return channelsFor(codi)[0] ?? 'link';
}

/** ¿El servidor dijo que la cuenta aún no tiene CoDi? Entonces se cambia a tarjeta sin perder lo escrito. */
export function isCodiOff(error: unknown): boolean {
  return typeof error === 'object' && error !== null && (error as { type?: unknown }).type === 'CODI_NOT_ENABLED';
}
