import { expect, test } from '@playwright/test';
import { enterAsOrganizer, unique } from './helpers';

test('16 · el organizador abre una cuenta y cada quien paga su parte desde su celular', async ({ page, browser }) => {
  const title = unique('Cena de fin de año');
  await page.goto('/organizar');
  await enterAsOrganizer(page);
  await page.getByRole('radio', { name: /Cuenta entre varios/ }).check();
  await page.getByLabel('Nombre de la bolsa').fill(title);
  await page.getByLabel('Total de la cuenta (pesos)').fill('1000');
  await page.getByLabel('Personas, una por renglón').fill('Ana\nBeto\nCaro: 400');
  await page.getByRole('button', { name: 'Abrir la bolsa' }).click();

  await expect(page.getByRole('heading', { level: 1, name: title })).toBeVisible();
  await expect(page.getByTestId('grid-summary')).toHaveText('0 de 3 partes pagadas, $0 cobrados, faltan $1,000.');
  await expect(page.getByRole('row', { name: /Ana/ })).toContainText('$300');

  // Ana abre la página compartida en su celular.
  const phone = await browser.newPage();
  await phone.goto(await page.getByRole('link', { name: 'Página para compartir' }).getAttribute('href') ?? '/');
  await phone.getByRole('radio', { name: /Ana/ }).check();
  await phone.getByLabel('Tu celular (10 dígitos)').fill('55 1234 5678');
  await phone.getByRole('button', { name: 'Pagar mi parte' }).click();
  await expect(phone.getByRole('heading', { name: 'Revisa la app de tu banco' })).toBeFocused();
  await expect(phone.getByText(/al celular ••••5678/)).toBeVisible();
  await phone.getByRole('button', { name: 'Simular pago del banco (demo)' }).click();
  await expect(phone.getByRole('heading', { name: '¡Quedó! Tu pago está confirmado' })).toBeVisible();

  // El panel del organizador se entera solo.
  await expect(page.getByTestId('paid')).toHaveText('$300');
  await expect(page.getByTestId('announcer')).toHaveText('Ana ya pagó.');
  await expect(page.getByTestId('deliveries')).toContainText('aplicado');
  await phone.close();
});

test('16 · la liga personal llega con la parte ya elegida', async ({ page, request }) => {
  const res = await request.post('/api/pools', {
    headers: { Authorization: 'Bearer e2e-token-cuadra-123456' },
    data: { kind: 'split', title: unique('Renta'), total: 900, people: [{ name: 'Lalo' }, { name: 'Mar' }, { name: 'Nico' }] },
  });
  const pool = (await res.json()) as { id: string; slots: { id: string; label: string }[] };
  const mar = pool.slots.find((s) => s.label === 'Mar');
  await page.goto(`/b/${pool.id}/c/${mar?.id ?? ''}`);
  await expect(page.getByRole('radio', { name: /Mar/ })).toBeChecked();
});
