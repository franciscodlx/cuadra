/**
 * Listas que el organizador escribe o pega (de WhatsApp, de una hoja): una línea por renglón.
 * Personas: «Ana» o «Ana: 350» / «Ana $350». Facturas: «F-101, Ferretería López, 1500» (o separadas por tabulador / punto y coma).
 * Devuelve los renglones válidos y los números de renglón que no se entendieron.
 */
export interface Parsed<T> {
  items: T[];
  invalid: number[];
}

const amountOf = (raw: string): number | null => {
  const n = Number(raw.replace(/[$\s,]/g, ''));
  return Number.isFinite(n) && n > 0 ? Math.round(n * 100) / 100 : null;
};

const lines = (text: string) =>
  text
    .split(/\r?\n/)
    .map((l, i) => ({ text: l.trim(), n: i + 1 }))
    .filter((l) => l.text !== '');

export function parsePeople(text: string): Parsed<{ name: string; amount?: number }> {
  const items: { name: string; amount?: number }[] = [];
  const invalid: number[] = [];
  for (const { text: line, n } of lines(text)) {
    const m = /^(.+?)\s*(?::|\$|=|\s-\s)\s*\$?\s*([\d.,]+)\s*$/.exec(line);
    if (m) {
      const amount = amountOf(m[2] ?? '');
      const name = (m[1] ?? '').replace(/[:$=-]\s*$/, '').trim();
      if (amount === null || name === '') invalid.push(n);
      else items.push({ name: name.slice(0, 60), amount });
    } else {
      items.push({ name: line.slice(0, 60) });
    }
  }
  return { items, invalid };
}

export function parseInvoices(text: string): Parsed<{ folio: string; customer?: string; amount: number }> {
  const items: { folio: string; customer?: string; amount: number }[] = [];
  const invalid: number[] = [];
  for (const { text: line, n } of lines(text)) {
    // Con tabulador o punto y coma, la coma puede ser separador de miles («2,300»).
    const parts = line.split(/[;\t]/.test(line) ? /[;\t]/ : ',').map((p) => p.trim());
    const amount = amountOf(parts.at(-1) ?? '');
    const folio = parts[0] ?? '';
    if (parts.length < 2 || amount === null || folio === '') {
      invalid.push(n);
      continue;
    }
    const customer = parts.slice(1, -1).join(', ');
    items.push({ folio: folio.slice(0, 60), ...(customer ? { customer: customer.slice(0, 140) } : {}), amount });
  }
  return { items, invalid };
}
