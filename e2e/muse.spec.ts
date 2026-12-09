import AxeBuilder from '@axe-core/playwright';
import { expect, type Page, test } from '@playwright/test';
import { auth, enterAsOrganizer, openPool, payFor } from './helpers';

/*
 * Muse como agente (ADR 0008). En E2E corre el asistente guionado (sin red, determinista) por el
 * MISMO ciclo de herramientas; el contrato con Muse se prueba en Pest con Http::fake.
 */

const audit = async (page: Page) => {
  const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice']).analyze();
  expect(results.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`)).toEqual([]);
};

async function askMuse(page: Page, text: string) {
  await page.getByRole('textbox', { name: /¿Qué vas a cobrar\?|Tu respuesta/ }).fill(text);
  await page.getByRole('button', { name: /Pedir borrador|Responder/ }).click();
}

test('Muse arma la cuenta: borrador a lápiz, y solo existe cuando quien organiza la abre', async ({ page, request }) => {
  const title = `Cena ${Math.random().toString(36).slice(2, 6)}`;
  await page.goto('/organizar');
  await enterAsOrganizer(page);

  await askMuse(page, `«${title}» de $1,200 entre Ana, Luis y Sofi`);
  const draft = page.getByTestId('draft');
  await expect(draft).toContainText('Borrador: todavía no existe ni cobra');
  await expect(draft.getByRole('heading', { name: title })).toBeVisible();
  await expect(draft.getByRole('list', { name: 'Cupos del borrador' }).getByRole('listitem')).toHaveText([/Ana\s*\$400/, /Luis\s*\$400/, /Sofi\s*\$400/]);
  await expect(page.getByTestId('announcer')).toContainText('El borrador está abajo.');

  // Todavía no existe.
  const before = (await (await request.get('/api/pools', { headers: auth })).json()) as { pools: { title: string }[] };
  expect(before.pools.map((p) => p.title)).not.toContain(title);

  await draft.getByText('Cómo lo armó (2 pasos)').click();
  await expect(draft.getByRole('listitem').filter({ hasText: 'Calculó las partes de 3 personas' })).toBeVisible();

  await draft.getByRole('button', { name: 'Abrir esta bolsa' }).click();
  await expect(page.getByRole('heading', { level: 1, name: title })).toBeVisible();
  await expect(page.getByRole('region', { name: 'Tabla de cupos' }).getByRole('row')).toHaveCount(4);
});

test('Muse pregunta lo que falta y recuerda la conversación', async ({ page }) => {
  await page.goto('/organizar');
  await enterAsOrganizer(page);

  await askMuse(page, 'Vamos a dividir la cena entre Paty y Juan');
  const chat = page.getByRole('list', { name: 'Conversación con Muse' });
  await expect(chat.getByRole('listitem').last()).toHaveText('Muse:¿De cuánto es la cuenta?');
  await expect(page.getByTestId('draft')).toHaveCount(0);

  await askMuse(page, 'Fueron $700');
  await expect(page.getByTestId('draft')).toContainText('$700');
});

test('el borrador se puede ajustar en el formulario antes de abrirlo', async ({ page }) => {
  await page.goto('/organizar');
  await enterAsOrganizer(page);
  await askMuse(page, 'Taller de cerámica, 12 lugares a $350, apartado de 15 minutos');
  await page.getByRole('button', { name: 'Ajustarla en el formulario' }).click();

  await expect(page.getByRole('heading', { name: 'Ajusta el borrador' })).toBeFocused();
  await expect(page.getByRole('radio', { name: /Taller/ })).toBeChecked();
  await expect(page.getByLabel('Nombre de la bolsa')).toHaveValue('Taller de cerámica');
  await expect(page.getByLabel('Lugares', { exact: true })).toHaveValue('12');
  await expect(page.getByLabel('Precio por lugar (pesos)')).toHaveValue('350');
  await expect(page.getByLabel(/Minutos que se aparta/)).toHaveValue('15');

  await page.getByLabel('Lugares', { exact: true }).fill('10');
  await page.getByRole('button', { name: 'Abrir la bolsa' }).click();
  await expect(page.getByTestId('seats')).toHaveText('10');
});

test('la foto del ticket se reduce en el navegador y viaja al agente', async ({ page }) => {
  await page.goto('/organizar');
  await enterAsOrganizer(page);
  // 1×1 PNG: suficiente para recorrer el camino (createImageBitmap → canvas → data: URL → API).
  const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');
  await page.getByLabel('Subir foto del ticket').setInputFiles({ name: 'ticket.png', mimeType: 'image/png', buffer: png });
  await expect(page.getByRole('button', { name: 'Quitar la foto ticket.png' })).toBeVisible();
  await page.getByRole('button', { name: 'Pedir borrador' }).click();

  // Sin Muse (E2E), el asistente lo dice y pide los datos.
  await expect(page.getByRole('list', { name: 'Conversación con Muse' })).toContainText('no puedo leer la foto');
  await expect(page.getByRole('button', { name: /Quitar la foto/ })).toHaveCount(0);
});

for (const scheme of ['light', 'dark'] as const) {
  test(`17 · tarjeta colectiva: se propone, se confirma y se firma en cuadrícula (${scheme === 'light' ? 'claro' : 'oscuro'})`, async ({ page, request }) => {
    await page.emulateMedia({ colorScheme: scheme });
    const pool = await openPool(request, { kind: 'gift', goal: 900 });
    await payFor(request, pool.id, { name: 'Abuela', amount: 300, message: 'Con todo mi cariño' });
    await payFor(request, pool.id, { name: 'Tío Memo', amount: 200 });

    await page.goto(`/organizar?bolsa=${pool.id}`);
    await enterAsOrganizer(page);
    const editor = page.getByRole('region', { name: 'Tarjeta colectiva' });
    await editor.getByRole('button', { name: /la proponga/ }).click();
    const dedication = editor.getByLabel('Dedicatoria');
    await expect(dedication).toHaveValue(/con mucho cariño de Abuela y Tío Memo/);
    await expect(editor.getByRole('status')).toContainText('Revísala y guárdala');
    await audit(page);

    await dedication.fill('Para Lupita, de parte de toda la familia: ¡feliz cumpleaños!');
    await editor.getByRole('button', { name: 'Guardar dedicatoria' }).click();
    await expect(editor.getByRole('status')).toHaveText('Dedicatoria guardada: ya aparece en la tarjeta.');

    await page.goto(`/b/${pool.id}/tarjeta`);
    await expect(page.getByTestId('dedication')).toHaveText('Para Lupita, de parte de toda la familia: ¡feliz cumpleaños!');
    const signers = page.getByRole('list', { name: 'Firman 2 personas' }).getByRole('listitem');
    await expect(signers).toHaveText([/Con todo mi cariño.*Abuela/, /Tío Memo/]);
    await audit(page);
  });
}

test('el borrador y la conversación pasan axe', async ({ page }) => {
  await page.goto('/organizar');
  await enterAsOrganizer(page);
  await askMuse(page, 'Regalo para Mariana, queremos juntar $3,000');
  await expect(page.getByTestId('draft')).toContainText('Regalo para Mariana');
  await audit(page);
});
