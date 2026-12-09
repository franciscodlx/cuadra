import { describe, expect, it } from 'vitest';
import { parseInvoices, parsePeople } from './parse';

describe('parsePeople', () => {
  it('nombres solos se reparten; con monto quedan fijos', () => {
    expect(parsePeople('Ana\n  \nBeto: 350\nCaro $1,200.50\nDani = 99')).toEqual({
      items: [{ name: 'Ana' }, { name: 'Beto', amount: 350 }, { name: 'Caro', amount: 1200.5 }, { name: 'Dani', amount: 99 }],
      invalid: [],
    });
  });

  it('señala el renglón con monto inválido', () => {
    expect(parsePeople('Ana: 0\nBeto').invalid).toEqual([1]);
  });
});

describe('parseInvoices', () => {
  it('folio, cliente y monto separados por coma, punto y coma o tabulador', () => {
    expect(parseInvoices('F-101, Ferretería López, 1500\nF-102;2,300\nF-103\tAbarrotes, Sur\t$90')).toEqual({
      items: [
        { folio: 'F-101', customer: 'Ferretería López', amount: 1500 },
        { folio: 'F-102', amount: 2300 },
        { folio: 'F-103', customer: 'Abarrotes, Sur', amount: 90 },
      ],
      invalid: [],
    });
  });

  it('sin monto no es factura', () => {
    expect(parseInvoices('F-101, López\nF-102, 50').invalid).toEqual([1]);
  });
});
