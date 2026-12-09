import { expect, test } from '@playwright/test';
import { auth, bankPays, enterAsOrganizer, openPool, requestPayment } from './helpers';

const tag = () => Math.random().toString(36).slice(2, 6).toUpperCase();

test('19 · un pago con un QR viejo queda por revisar y se asigna con la sugerencia', async ({ page, request }) => {
  const folio = `Z-${tag()}`;
  const pool = await openPool(request, { kind: 'invoices', invoices: [{ folio, customer: 'Mercería Gómez', amount: 640 }, { folio: `${folio}B`, amount: 99 }] });
  const concept = `pago fact ${folio} merceria`;
  expect((await request.post('/api/simulator/deposits', { headers: auth, data: { amount: 640, concept } })).status()).toBe(202);

  await page.goto('/organizar?vista=pagos');
  await enterAsOrganizer(page);
  await expect(page.getByRole('heading', { name: 'Pagos por revisar', level: 1 })).toBeVisible();
  const card = page.getByRole('article').filter({ hasText: concept });
  await expect(card).toBeVisible();
  await expect(card.getByText('Llegó por un QR que Cuadra no emitió')).toBeVisible();
  const pick = card.getByRole('radio', { name: new RegExp(`^${folio} · Mercería Gómez`) });
  await expect(pick).toBeChecked();
  await expect(card.getByText(`El concepto menciona el folio ${folio}`)).toBeVisible();
  await expect(card.getByText('Muy probable')).toBeVisible();

  page.once('dialog', (d) => void d.accept());
  await card.getByRole('button', { name: `Asignar a ${folio}` }).click();
  await expect(page.getByRole('status').filter({ hasText: `quedó en ${folio}` })).toBeVisible();
  await expect(card).toHaveCount(0);

  await page.goto(`/organizar?bolsa=${pool.id}`);
  await expect(page.getByRole('row', { name: new RegExp(`^${folio} `) })).toContainText('Pagado');
});

test('19 · con su referencia de 7 dígitos se concilia sola; sin pistas se descarta con una nota', async ({ page, request }) => {
  const folio = `R-${tag()}`;
  const pool = await openPool(request, { kind: 'invoices', invoices: [{ folio, amount: 500 }] });
  const ref = pool.slots[0]?.reference ?? '';
  await request.post('/api/simulator/deposits', { headers: auth, data: { amount: 200, concept: 'abono', numRef: ref } });
  const concept = `regalo ${tag()}`;
  await request.post('/api/simulator/deposits', { headers: auth, data: { amount: 13, concept } });

  await page.goto(`/organizar?bolsa=${pool.id}`);
  await enterAsOrganizer(page);
  await expect(page.getByRole('row', { name: new RegExp(`^${folio} `) })).toContainText('Abonado');
  await expect(page.getByTestId('deliveries')).toContainText('aplicado');

  await page.getByRole('link', { name: /Pagos por revisar/ }).click();
  const card = page.getByRole('article').filter({ hasText: concept });
  await expect(card.getByText('Sin pistas claras')).toBeVisible();
  await expect(card.getByRole('button', { name: 'Elige una sugerencia' })).toBeDisabled();
  await card.getByRole('button', { name: 'No es de ninguna bolsa' }).click();
  await card.getByLabel('¿Qué pasó con este pago?').fill('Era de otro negocio; lo devolví por SPEI');
  await card.getByRole('button', { name: 'Descartar con esta nota' }).click();
  await expect(page.getByRole('status').filter({ hasText: 'quedó descartado' })).toBeVisible();
  await expect(page.getByText(`«${concept}» · descartado`)).toBeVisible();
});

test('19 · importa facturas de un CSV de Excel (Windows-1252, «;») con vista previa', async ({ page, request }) => {
  const pool = await openPool(request, { kind: 'invoices', invoices: [{ folio: 'F-1', amount: 100 }] });
  const a = `C-${tag()}`;
  const csv = `Folio;Razón social;Importe\n${a};Panadería Ñandú;1.250,50\nF-1;Repetida;100\n;Sin folio;5\n`;
  const latin1 = Buffer.from(Array.from(csv, (ch) => ch.charCodeAt(0)));

  await page.goto(`/organizar?bolsa=${pool.id}`);
  await enterAsOrganizer(page);
  await page.getByLabel('Importar facturas desde un archivo CSV').setInputFiles({ name: 'cobranza.csv', mimeType: 'text/csv', buffer: latin1 });
  const preview = page.getByRole('region', { name: 'Vista previa de cobranza.csv' });
  await expect(preview).toContainText('2 facturas listas · 1 renglón con problemas');
  await expect(preview).toContainText('Panadería Ñandú');
  await expect(preview).toContainText('Renglón 4: Falta el folio');
  await preview.getByRole('button', { name: 'Agregar 2 facturas' }).click();
  await expect(page.getByRole('status').filter({ hasText: 'Se agregó 1 factura; 1 ya estaban (F-1)' })).toBeVisible();
  await expect(page.getByRole('row', { name: new RegExp(`^${a} `) })).toContainText('$1,250.50');
});

test('cierre: cuadra, marca lo devuelto y baja el CSV', async ({ page, request }) => {
  const pool = await openPool(request, { kind: 'split', total: 300, people: [{ name: 'Ana' }, { name: 'Beto' }] });
  await bankPays(request, await requestPayment(request, pool.id, { slotId: pool.slots[0]?.id }), 200);

  await page.goto(`/organizar?bolsa=${pool.id}`);
  await enterAsOrganizer(page);
  await expect(page.getByTestId('refunds')).toHaveText('1');
  await page.getByRole('button', { name: 'Ver el reporte de cierre' }).click();
  const report = page.getByTestId('closing-report');
  await expect(report).toContainText('Cuadra: $200.00 MXN en 1 cargo de Pey');
  await expect(report).toContainText('Falta devolver $50.00 MXN');

  page.once('dialog', (d) => void d.accept());
  await page.getByRole('button', { name: 'Ya le devolví a Ana' }).click();
  await expect(page.getByTestId('refunded')).toContainText('Ana ($50)');
  await expect(page.getByText('Llegaron cambios desde que lo armaste')).toBeVisible();
  await page.getByRole('button', { name: 'Actualizar el reporte' }).click();
  await expect(report).toContainText('Sin devoluciones pendientes');

  const download = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Descargar CSV' }).click();
  expect((await download).suggestedFilename()).toMatch(/^cierre-bolsa-.*\.csv$/);
});
