import AxeBuilder from '@axe-core/playwright';
import { expect, type Page, test } from '@playwright/test';
import { auth, enterAsOrganizer, openPool, payFor, requestPayment } from './helpers';

const audit = async (page: Page) => {
  const results = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'])
    .analyze();
  expect(results.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`)).toEqual([]);
};

for (const scheme of ['light', 'dark'] as const) {
  test.describe(`modo ${scheme === 'light' ? 'claro' : 'oscuro'}`, () => {
    test.use({ colorScheme: scheme });

    test('portada, organizador y formulario de bolsa sin violaciones WCAG 2.2 AA', async ({ page, request }) => {
      const pool = await openPool(request, { kind: 'workshop', seats: 4, price: 100 });
      await payFor(request, pool.id, { name: 'Ana' });
      await requestPayment(request, pool.id, { name: 'Beto' });
      await page.goto('/');
      await audit(page);
      await page.goto('/organizar');
      await audit(page);
      await enterAsOrganizer(page);
      await expect(page.getByRole('heading', { name: 'Abrir una bolsa' })).toBeVisible();
      await audit(page);
      await page.goto(`/organizar?bolsa=${pool.id}`);
      await expect(page.getByTestId('paid')).toHaveText('$100');
      await audit(page);
    });

    test('pagos por revisar y reporte de cierre sin violaciones', async ({ page, request }) => {
      const pool = await openPool(request, { kind: 'invoices', invoices: [{ folio: 'AX-1', customer: 'Óptica Sol', amount: 300 }] });
      await request.post('/api/simulator/deposits', { headers: auth, data: { amount: 300, concept: 'pago AX-1 optica' } });
      await page.goto('/organizar?vista=pagos');
      await enterAsOrganizer(page);
      await expect(page.getByRole('article').first()).toBeVisible();
      await audit(page);
      await page.goto(`/organizar?bolsa=${pool.id}`);
      await page.getByRole('button', { name: 'Ver el reporte de cierre' }).click();
      await expect(page.getByTestId('closing-report')).toBeVisible();
      await audit(page);
    });

    test('celular, mesa y mostrador sin violaciones', async ({ page, request }) => {
      const split = await openPool(request, { kind: 'split', total: 300, people: [{ name: 'Ana' }, { name: 'Beto' }] });
      await payFor(request, split.id, { slotId: split.slots[0]?.id });
      await page.goto(`/b/${split.id}`);
      await expect(page.getByTestId('grid-summary')).toContainText('1 de 2');
      await audit(page);
      await page.getByRole('radio', { name: /Código QR/ }).check();
      await page.getByRole('button', { name: 'Pagar mi parte' }).click();
      await expect(page.getByRole('img', { name: /Código QR CoDi/ })).toBeVisible();
      await audit(page);
      await page.goto(`/mesa/${split.id}`);
      await expect(page.getByTestId('headline')).toBeVisible();
      await audit(page);
      const meals = await openPool(request, { kind: 'meals', price: 50 });
      await payFor(request, meals.id, { name: 'Lupita', units: 2, message: 'Provecho' });
      await page.goto(`/mostrador/${meals.id}`);
      await enterAsOrganizer(page);
      await page.getByRole('button', { name: 'Servir una comida' }).click();
      await expect(page.getByTestId('served')).toBeVisible();
      await audit(page);
    });
  });
}

test('se paga solo con teclado y el error del celular se anuncia', async ({ page, request }) => {
  const pool = await openPool(request, { kind: 'meals', price: 60 });
  await page.goto(`/b/${pool.id}`);
  await page.keyboard.press('Tab');
  await expect(page.getByRole('link', { name: 'Saltar al contenido' })).toBeFocused();
  await page.keyboard.press('Enter');

  await page.getByLabel('Tu nombre').fill('Rosa');
  const phone = page.getByLabel('Tu celular (10 dígitos)');
  await phone.fill('123');
  await phone.press('Enter');
  await expect(phone).toHaveAttribute('aria-invalid', 'true');
  await expect(page.getByText('Escribe un celular de 10 dígitos.')).toBeVisible();

  await phone.fill('5512345678');
  await phone.press('Enter');
  await expect(page.getByRole('heading', { name: 'Revisa la app de tu banco' })).toBeFocused();
});

test('el aviso de pago se anuncia sin recargar', async ({ page, request }) => {
  const pool = await openPool(request, { kind: 'split', total: 200, people: [{ name: 'Iris' }, { name: 'Jo' }] });
  await page.goto(`/b/${pool.id}`);
  await expect(page.getByTestId('connection')).toHaveText(/En vivo/);
  await payFor(request, pool.id, { slotId: pool.slots[1]?.id });
  await expect(page.getByTestId('announcer')).toHaveText('Jo ya pagó.');
  await expect(page.getByTestId('grid-summary')).toContainText('1 de 2 partes pagadas');
});
