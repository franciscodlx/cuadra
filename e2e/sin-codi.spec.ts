import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { openPool } from './helpers';

/*
 * Mientras Pey no active CoDi en la cuenta (ADR 0012): si el servidor responde CODI_NOT_ENABLED, la página cambia a
 * tarjeta sin perder lo escrito y el pago se confirma igual. No se apartó ni se cobró nada en el intento fallido.
 */
test('si CoDi no está activo, el celular cambia a tarjeta y el pago se confirma igual', async ({ page, request }) => {
  const pool = await openPool(request, { kind: 'gift', goal: 600 });
  let rejected = 0;
  await page.route(`**/api/pools/${pool.id}/payments`, async (route) => {
    const channel = (route.request().postDataJSON() as { channel?: string }).channel;
    if (channel !== 'link') {
      rejected++;
      await route.fulfill({
        status: 424,
        contentType: 'application/json',
        body: JSON.stringify({
          error: 'CoDi todavía no está activado en la cuenta de Pey. En cuanto lo activen, los cobros funcionan.',
          type: 'CODI_NOT_ENABLED',
        }),
      });
      return;
    }
    await route.continue();
  });

  await page.goto(`/b/${pool.id}`);
  await page.getByLabel('Tu nombre').fill('Tía Rosa');
  await page.getByRole('radio', { name: 'Otra cantidad' }).check();
  await page.getByLabel('Cantidad en pesos').fill('250');
  await page.getByRole('radio', { name: /Código QR/ }).check();
  await page.getByRole('button', { name: 'Aportar' }).click();

  await expect(page.getByRole('alert')).toContainText('CoDi todavía no está activo. No se cobró nada');
  await expect(page.getByTestId('codi-off')).toBeVisible();
  await expect(page.getByRole('radio', { name: /Código QR/ })).toHaveCount(0);
  await expect(page.getByRole('radio', { name: /Tarjeta/ })).toBeChecked();
  await expect(page.getByLabel('Tu nombre')).toHaveValue('Tía Rosa');
  const axe = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
  expect(axe.violations).toEqual([]);

  await page.getByRole('button', { name: 'Aportar' }).click();
  await expect(page.getByRole('heading', { name: 'Paga con tu tarjeta' })).toBeVisible();
  await expect(page.getByRole('link', { name: /Ir a pagar \$250 con tarjeta/ })).toBeVisible();
  await page.getByRole('button', { name: 'Simular pago del banco (demo)' }).click();
  await expect(page.getByRole('heading', { name: '¡Quedó! Tu pago está confirmado' })).toBeVisible();
  expect(rejected).toBe(1);
});
