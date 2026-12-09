import { type APIRequestContext, expect, type Page } from '@playwright/test';
import { ADMIN_TOKEN } from '../playwright.config';

export const unique = (prefix: string) => `${prefix} ${Math.random().toString(36).slice(2, 6)}`;
export const auth = { Authorization: `Bearer ${ADMIN_TOKEN}` };

export interface Slot {
  id: string;
  label: string;
  status: string;
  reference: string;
}
export interface Pool {
  id: string;
  kind: string;
  title: string;
  slots: Slot[];
}

/** Abre una bolsa por la API del organizador. */
export async function openPool(request: APIRequestContext, data: Record<string, unknown>): Promise<Pool> {
  const res = await request.post('/api/pools', { headers: auth, data: { title: unique('Bolsa'), ...data } });
  expect(res.status(), await res.text()).toBe(201);
  return (await res.json()) as Pool;
}

/** Pide un cobro por QR (como lo haría el celular) y devuelve el id del cobro. */
export async function requestPayment(request: APIRequestContext, poolId: string, data: Record<string, unknown>) {
  const res = await request.post(`/api/pools/${poolId}/payments`, { data: { channel: 'qr', ...data } });
  expect(res.status(), await res.text()).toBe(201);
  return ((await res.json()) as { paymentRequestId: string }).paymentRequestId;
}

/** El banco paga (simulador: aviso firmado al webhook real). */
export async function bankPays(request: APIRequestContext, paymentRequestId: string, amount?: number) {
  const res = await request.post('/api/simulator/payments', { data: { paymentRequestId, ...(amount ? { amount } : {}) } });
  expect(res.status()).toBe(202);
}

export async function payFor(request: APIRequestContext, poolId: string, data: Record<string, unknown>, amount?: number) {
  await bankPays(request, await requestPayment(request, poolId, data), amount);
}

export async function enterAsOrganizer(page: Page) {
  await page.getByLabel('Token del organizador').fill(ADMIN_TOKEN);
  await page.getByRole('button', { name: 'Entrar' }).click();
}
