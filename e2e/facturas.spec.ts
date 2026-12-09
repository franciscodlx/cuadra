import { expect, test } from '@playwright/test';
import { bankPays, enterAsOrganizer, openPool, requestPayment } from './helpers';

test('19 · cada cliente paga su factura con su liga; los abonos se suman solos y nadie ve facturas ajenas', async ({ page, request }) => {
  const pool = await openPool(request, {
    kind: 'invoices',
    invoices: [
      { folio: 'F-101', customer: 'Ferretería López', amount: 1500 },
      { folio: 'F-102', customer: 'Abarrotes Sur', amount: 800 },
    ],
  });
  const f101 = pool.slots.find((s) => s.label === 'F-101');
  if (!f101) throw new Error('falta F-101');

  // La página pública no enseña las facturas.
  await page.goto(`/b/${pool.id}`);
  await expect(page.getByText('Cada factura tiene su propia liga de pago.')).toBeVisible();
  await expect(page.getByText('Ferretería López')).toHaveCount(0);

  // Abono de $500 a F-101 y luego el resto.
  await bankPays(request, await requestPayment(request, pool.id, { slotId: f101.id }), 500);
  await page.goto(`/b/${pool.id}/c/${f101.id}`);
  await expect(page.getByTestId('balance')).toHaveText('$1,000 de $1,500');
  await page.getByRole('radio', { name: /Código QR/ }).check();
  await page.getByRole('button', { name: 'Pagar factura' }).click();
  await expect(page.getByRole('img', { name: /Código QR CoDi por \$1,000/ })).toBeVisible();
  await page.getByRole('button', { name: 'Simular pago del banco (demo)' }).click();
  await expect(page.getByRole('heading', { name: '¡Quedó! Tu pago está confirmado' })).toBeVisible();

  await page.goto(`/organizar?bolsa=${pool.id}`);
  await enterAsOrganizer(page);
  await expect(page.getByRole('row', { name: /F-101/ })).toContainText('Pagado');
  await expect(page.getByRole('row', { name: /F-102/ })).toContainText('Por pagar');
  await expect(page.getByTestId('paid')).toHaveText('$1,500');
});
