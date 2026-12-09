import { expect, test } from '@playwright/test';
import { enterAsOrganizer, openPool, payFor } from './helpers';

test('17 · cada quien aporta lo que quiere con un mensaje y la meta se completa', async ({ page, request }) => {
  const pool = await openPool(request, { kind: 'gift', goal: 600 });
  await payFor(request, pool.id, { name: 'Abuela', amount: 300, message: 'Con todo mi cariño' });

  await page.goto(`/b/${pool.id}`);
  await expect(page.getByTestId('grid-summary')).toHaveText('$300 de $600 (50 %), 1 persona aportó.');
  await expect(page.getByRole('region', { name: 'Quién ya aportó' }).or(page.locator('.messages'))).toContainText('Con todo mi cariño');

  await page.getByLabel('Tu nombre').fill('Tío Memo');
  await page.getByRole('radio', { name: 'Otra cantidad' }).check();
  await page.getByLabel('Cantidad en pesos').fill('300');
  await page.getByLabel(/Mensaje para la tarjeta/).fill('¡Felicidades!');
  await page.getByRole('radio', { name: /Código QR/ }).check();
  await page.getByRole('button', { name: 'Aportar' }).click();
  await page.getByRole('button', { name: 'Simular pago del banco (demo)' }).click();
  await expect(page.getByRole('heading', { name: '¡Quedó! Tu pago está confirmado' })).toBeVisible();
  await expect(page.getByTestId('completed')).toContainText('La meta se alcanzó.');
});

test('20 · el mostrador solo sirve comidas ya pagadas y dice quién invitó', async ({ page, request }) => {
  const pool = await openPool(request, { kind: 'meals', price: 85 });
  await page.goto(`/mostrador/${pool.id}`);
  await enterAsOrganizer(page);
  const serve = page.getByRole('button', { name: 'Servir una comida' });
  await expect(page.getByTestId('meals-available')).toHaveText('0');
  await expect(serve).toBeDisabled();

  await payFor(request, pool.id, { name: 'Lupita', units: 2, message: 'Buen provecho' });
  await expect(page.getByTestId('meals-available')).toHaveText('2');
  await serve.click();
  await expect(page.getByTestId('served')).toContainText('Hoy te invita Lupita.');
  await expect(page.getByTestId('served')).toContainText('«Buen provecho»');
  await expect(page.getByTestId('meals-available')).toHaveText('1');
  await serve.click();
  await expect(page.getByTestId('meals-available')).toHaveText('0');
  await expect(serve).toBeDisabled();
});
