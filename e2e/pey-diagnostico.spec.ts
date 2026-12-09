import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { enterAsOrganizer } from './helpers';

/*
 * El organizador ve qué le falta a su cuenta de Pey (ADR 0013). El servidor de E2E corre en simulador, así que el
 * diagnóstico real sería «simulator» (sin panel): aquí se reemplaza la respuesta por la de una key sin cuenta de pago.
 */
for (const scheme of ['light', 'dark'] as const) {
  test(`el organizador ve los pasos para activar los cobros en Pey (${scheme === 'light' ? 'claro' : 'oscuro'})`, async ({ page }) => {
    await page.emulateMedia({ colorScheme: scheme });
    let checks = 0;
    await page.route('**/api/operator/health', async (route) => {
      checks++;
      await route.fulfill({
        contentType: 'application/json',
        body: JSON.stringify({
          mode: 'live',
          pey: null,
          diagnosis: {
            status: 'no_payment_accounts',
            title: 'La API key no tiene una cuenta de pago vinculada: Pey no deja cobrar con tarjeta ni con CoDi.',
            steps: ['En portal.pey.mx → Finanzas, crea una cuenta de pago «stripe».', 'En portal.pey.mx → Desarrollador, vincúlala a la key.'],
            card: false,
            codi: false,
          },
        }),
      });
    });

    await page.goto('/organizar');
    await enterAsOrganizer(page);
    const panel = page.getByRole('region', { name: 'Tu cuenta de Pey' });
    await expect(panel).toContainText('no tiene una cuenta de pago vinculada');
    await expect(panel.getByRole('listitem')).toHaveCount(2);

    const axe = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(axe.violations).toEqual([]);

    await panel.getByRole('button', { name: 'Revisar otra vez' }).click();
    await expect.poll(() => checks).toBeGreaterThan(1);
  });
}

test('en simulador el panel no aparece', async ({ page }) => {
  await page.goto('/organizar');
  await enterAsOrganizer(page);
  await expect(page.getByRole('heading', { name: 'Tus bolsas' })).toBeVisible();
  await expect(page.getByTestId('pey-status')).toHaveCount(0);
});
