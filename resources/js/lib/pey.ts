import type { PeyDiagnosis } from '../api';

/** ¿Hay algo que quien organiza deba hacer en Pey? (ADR 0013) */
export function needsAttention(d: PeyDiagnosis): boolean {
  return d.status !== 'ok' && d.status !== 'simulator';
}
