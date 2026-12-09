import { describe, expect, it } from 'vitest';
import type { PeyDiagnosis } from '../api';
import { needsAttention } from './pey';

const d = (status: PeyDiagnosis['status']): PeyDiagnosis => ({ status, title: 't', steps: [], card: null, codi: null });

describe('needsAttention', () => {
  it('calla cuando Pey cobra o es el simulador', () => {
    expect(needsAttention(d('ok'))).toBe(false);
    expect(needsAttention(d('simulator'))).toBe(false);
  });

  it('avisa cuando falta algo en la cuenta', () => {
    for (const s of ['no_payment_accounts', 'key_rejected', 'codi_pending', 'codi_error', 'unreachable', 'untested'] as const) {
      expect(needsAttention(d(s))).toBe(true);
    }
  });
});
