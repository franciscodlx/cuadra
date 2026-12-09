import type { OpenPoolInput, Proposal } from '../api';
import { kindNames, money, plural } from './format';

const pesos = (n: number) => money(Math.round(n * 100));

/** Personas como las escribe quien organiza: «Ana» o «Ana: 350». Para prellenar el formulario. */
export function peopleText(people: OpenPoolInput['people'] = []): string {
  return people.map((p) => (p.amount === undefined ? p.name : `${p.name}: ${p.amount}`)).join('\n');
}

/** Facturas como se pegan: «F-101, Papelería Luna, 1800». */
export function invoicesText(invoices: OpenPoolInput['invoices'] = []): string {
  return invoices.map((i) => [i.folio, i.customer ?? '', String(i.amount)].filter((x, n) => n !== 1 || x !== '').join(', ')).join('\n');
}

/** Las cifras de una propuesta, en frases cortas para la tarjeta de «Borrador». */
export function proposalFacts(p: Proposal): { label: string; value: string }[] {
  const facts = [{ label: 'Tipo', value: kindNames[p.kind].name }];
  if (p.total !== undefined) facts.push({ label: 'Total', value: pesos(p.total) });
  if (p.goal !== undefined) facts.push({ label: 'Meta', value: pesos(p.goal) });
  if (p.seats !== undefined) facts.push({ label: 'Lugares', value: String(p.seats) });
  if (p.price !== undefined) facts.push({ label: p.kind === 'meals' ? 'Precio por comida' : 'Precio por lugar', value: pesos(p.price) });
  if (p.holdMinutes !== undefined) facts.push({ label: 'Apartado', value: plural(p.holdMinutes, 'minuto', 'minutos') });
  if (p.people?.length) facts.push({ label: 'Personas', value: String(p.people.length) });
  if (p.invoices?.length) {
    const sum = p.invoices.reduce((acc, i) => acc + i.amount, 0);
    facts.push({ label: 'Facturas', value: `${p.invoices.length} · ${pesos(sum)}` });
  }
  return facts;
}

/** La propuesta lista para POST /api/pools (sin la vista previa, que solo es para mirar). */
export function toOpenInput(p: Proposal): OpenPoolInput {
  const { preview, ...input } = p;
  return input;
}
