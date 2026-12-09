/**
 * Texto de un CSV tal como llega del archivo: UTF-8 (con o sin BOM) o, si no es UTF-8 válido, Windows-1252
 * (Excel en Windows). Así «Panadería» no llega como «Panader�a» (ADR 0010).
 */
export function decodeCsv(bytes: ArrayBuffer): string {
  try {
    return new TextDecoder('utf-8', { fatal: true }).decode(bytes).replace(/^﻿/, '');
  } catch {
    return new TextDecoder('windows-1252').decode(bytes);
  }
}

export const MAX_CSV_BYTES = 200_000;

/** Qué tan segura es una sugerencia, en palabras. */
export const confidenceNames: Record<'alta' | 'media' | 'baja', string> = {
  alta: 'Muy probable',
  media: 'Probable',
  baja: 'Posible',
};

/** De dónde salió un cargo en el reporte de cierre. */
export const chargeSourceNames: Record<'cobro' | 'referencia' | 'a mano', string> = {
  cobro: 'su cobro',
  referencia: 'por referencia',
  'a mano': 'asignado a mano',
};
