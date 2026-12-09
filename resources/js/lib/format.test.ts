import { describe, expect, it } from 'vitest';
import { countdown, money, phoneDigits, plural } from './format';

describe('format', () => {
  it('muestra pesos sin centavos cuando son exactos', () => {
    expect(money(150000)).toBe('$1,500');
    expect(money(33334)).toBe('$333.34');
    expect(money(0)).toBe('$0');
  });

  it('pluraliza', () => {
    expect(plural(1, 'lugar', 'lugares')).toBe('1 lugar');
    expect(plural(3, 'lugar', 'lugares')).toBe('3 lugares');
  });

  it('cuenta hacia atrás sin pasar de cero', () => {
    const now = Date.parse('2026-12-08T10:00:00Z');
    expect(countdown('2026-12-08T10:04:05Z', now)).toBe('4:05');
    expect(countdown('2026-12-08T09:59:00Z', now)).toBe('0:00');
  });

  it('acepta celulares con +52, espacios o guiones', () => {
    expect(phoneDigits('55 1234 5678')).toBe('5512345678');
    expect(phoneDigits('+52 55-1234-5678')).toBe('5512345678');
    expect(phoneDigits('123')).toBeNull();
  });
});
