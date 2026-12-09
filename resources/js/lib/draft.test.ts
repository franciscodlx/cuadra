import { describe, expect, it } from 'vitest';
import { invoicesText, peopleText, proposalFacts, toOpenInput } from './draft';

describe('propuesta del agente', () => {
  it('prellena personas y facturas como las escribe quien organiza', () => {
    expect(peopleText([{ name: 'Ana' }, { name: 'Luis', amount: 350.5 }])).toBe('Ana\nLuis: 350.5');
    expect(invoicesText([{ folio: 'F-1', customer: 'Luna', amount: 1800 }, { folio: 'F-2', amount: 90 }])).toBe('F-1, Luna, 1800\nF-2, 90');
  });

  it('resume las cifras con montos legibles', () => {
    const facts = proposalFacts({ kind: 'workshop', title: 'Cerámica', seats: 12, price: 350, holdMinutes: 10 });
    expect(facts.map((f) => f.label)).toEqual(['Tipo', 'Lugares', 'Precio por lugar', 'Apartado']);
    expect(facts[3]?.value).toBe('10 minutos');
    expect(proposalFacts({ kind: 'invoices', title: 'x', invoices: [{ folio: 'a', amount: 1000 }, { folio: 'b', amount: 750.5 }] }).at(-1)?.value).toMatch(/^2 · \$1,750\.50/);
  });

  it('quita la vista previa antes de abrirla', () => {
    expect(toOpenInput({ kind: 'gift', title: 'Regalo', goal: 3000, preview: [] })).toEqual({ kind: 'gift', title: 'Regalo', goal: 3000 });
  });
});
