import { expect, test } from '@playwright/test';

test('las pantallas mandan CSP y no se pueden incrustar', async ({ request }) => {
  const res = await request.get('/');
  const csp = res.headers()['content-security-policy'] ?? '';
  expect(csp).toContain("script-src 'self'");
  expect(csp).toContain("frame-ancestors 'none'");
  expect(csp).toContain('ws://127.0.0.1:7288');
});

test('sin token del organizador no se abren bolsas ni se sirven comidas', async ({ request }) => {
  expect((await request.post('/api/pools', { data: { kind: 'gift', title: 'x', goal: 10 } })).status()).toBe(401);
  expect((await request.get('/api/operator/webhooks')).status()).toBe(401);
});

test('un token equivocado regresa a la entrada con el motivo', async ({ page }) => {
  await page.goto('/organizar');
  await page.getByLabel('Token del organizador').fill('no-es-el-token');
  await page.getByRole('button', { name: 'Entrar' }).click();
  await expect(page.getByRole('alert')).toContainText('Ese token no coincide');
});
