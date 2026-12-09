import type { PoolEvent } from '../api';
import { money, plural } from './format';

/**
 * Un hecho de la bolsa en una frase para personas: el aviso que se anuncia (aria-live) y la
 * línea del tablero de la mesa. null = no vale la pena anunciarlo (p. ej. alguien abrió un cobro).
 */
export function describeEvent(e: PoolEvent): string | null {
  const p = e.payload;
  const label = typeof p['label'] === 'string' ? p['label'] : 'Alguien';
  const units = typeof p['units'] === 'number' ? p['units'] : 1;
  const cents = (key: string) => (typeof p[key] === 'number' ? (p[key] as number) : 0);

  switch (e.type) {
    case 'SlotPaid':
      return units > 1 ? `${label} pagó ${plural(units, 'lugar', 'lugares')}.` : `${label} ya pagó.`;
    case 'PaymentReceived':
      return p['status'] === 'partial' ? `${label} abonó ${money(cents('amountCents'))}.` : null;
    case 'HoldExpired':
      return `Se liberó el lugar que apartó ${label}.`;
    case 'RefundNeeded':
      return `${label} pagó cuando ya no había lugar: queda por devolver.`;
    case 'Overpaid':
      return `${label} pagó de más: queda por devolver la diferencia.`;
    case 'PoolCompleted':
      return '¡Cuadró! La bolsa está completa.';
    case 'PoolClosed':
      return 'La bolsa se cerró.';
    case 'RefundSettled':
      return `Se devolvió ${money(cents('amountCents'))} a ${label}.`;
    case 'CardDedicated':
      return 'La tarjeta colectiva ya tiene dedicatoria.';
    case 'MealServed':
      return `Se sirvió una comida que invitó ${typeof p['sponsor'] === 'string' ? p['sponsor'] : 'alguien'}.`;
    default:
      return null;
  }
}
