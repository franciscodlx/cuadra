import type { PoolKind, SlotStatus } from '../api';

const mxn = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });
const mxnRound = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN', maximumFractionDigits: 0 });

/** $1,234.50, o $1,235 sin centavos cuando son exactos (más fácil de leer en pantalla grande). */
export function money(cents: number): string {
  return cents % 100 === 0 ? mxnRound.format(cents / 100) : mxn.format(cents / 100);
}

export function plural(n: number, one: string, many: string): string {
  return `${n} ${n === 1 ? one : many}`;
}

export const kindNames: Record<PoolKind, { name: string; hint: string }> = {
  split: { name: 'Cuenta entre varios', hint: 'Divide un total y cada quien paga su parte.' },
  gift: { name: 'Regalo colectivo', hint: 'Una meta y cada quien aporta lo que quiera, con un mensaje.' },
  workshop: { name: 'Taller con lugares', hint: 'El lugar es tuyo cuando pagas; se aparta unos minutos.' },
  invoices: { name: 'Cobranza de facturas', hint: 'Cada factura con su referencia; los abonos se suman solos.' },
  meals: { name: 'Comidas patrocinadas', hint: 'Alguien paga comidas y el mostrador las sirve.' },
};

export const slotStatusNames: Record<SlotStatus, string> = {
  pending: 'Por pagar',
  held: 'Apartado',
  partial: 'Abonado',
  paid: 'Pagado',
  expired: 'Venció',
  overflow: 'Por devolver',
};

/** Minutos y segundos que faltan: «4:05». Nunca negativo. */
export function countdown(untilIso: string, nowMs: number): string {
  const s = Math.max(0, Math.floor((Date.parse(untilIso) - nowMs) / 1000));
  return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
}

/** 10 dígitos de un celular mexicano escrito con espacios, guiones o +52. */
export function phoneDigits(raw: string): string | null {
  const digits = raw.replace(/\D/g, '').replace(/^52(?=\d{10}$)/, '');
  return /^\d{10}$/.test(digits) ? digits : null;
}
