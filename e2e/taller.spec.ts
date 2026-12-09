import { expect, test } from '@playwright/test';
import { openPool, payFor, requestPayment } from './helpers';

test('18 · el lugar se aparta mientras pagas y nadie más lo puede tomar', async ({ page, browser, request }) => {
  const pool = await openPool(request, { kind: 'workshop', seats: 2, price: 450 });
  await payFor(request, pool.id, { name: 'Ana' });

  await page.goto(`/b/${pool.id}`);
  await expect(page.getByTestId('grid')).toHaveAttribute('aria-label', '1 de 2 lugares pagados, 0 apartados y 1 libre.');
  await page.getByLabel('Tu nombre').fill('Beto');
  await page.getByRole('radio', { name: /Código QR/ }).check();
  await page.getByRole('button', { name: 'Apartar y pagar' }).click();
  await expect(page.getByRole('img', { name: /Código QR CoDi por \$450/ })).toBeVisible();
  await expect(page.getByTestId('hold')).toContainText(/Tu lugar está apartado en \d+:\d\d min/);

  // Otra persona llega tarde: ya no hay lugar libre.
  const late = await browser.newPage();
  await late.goto(`/b/${pool.id}`);
  await expect(late.getByTestId('sold-out')).toBeVisible();

  await page.getByRole('button', { name: 'Simular pago del banco (demo)' }).click();
  await expect(page.getByRole('heading', { name: '¡Quedó! Tu pago está confirmado' })).toBeVisible();
  await expect(late.getByTestId('completed')).toContainText('Todos los lugares están pagados.');
  await late.close();
});

test('18 · la pantalla de mesa cuenta los lugares libres en vivo', async ({ page, request }) => {
  const pool = await openPool(request, { kind: 'workshop', seats: 3, price: 200 });
  await page.goto(`/mesa/${pool.id}`);
  await expect(page.getByTestId('headline')).toHaveText('3 lugares libres');
  await payFor(request, pool.id, { name: 'Caro', units: 2 });
  await expect(page.getByTestId('headline')).toHaveText('1 lugar libre');
  await expect(page.getByTestId('ticker')).toContainText('Caro pagó 2 lugares.');
  await requestPayment(request, pool.id, { name: 'Dani' });
  await expect(page.getByTestId('grid')).toHaveAttribute('aria-label', '2 de 3 lugares pagados, 1 apartado y 0 libres.');
});
