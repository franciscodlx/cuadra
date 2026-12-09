/** Cliente de la API de Cuadra. Tipos espejo de GetPoolView, PaymentTicket y GetPaymentStatus. */
export type PoolKind = 'split' | 'gift' | 'workshop' | 'invoices' | 'meals';
export type PoolStatus = 'open' | 'completed' | 'closed';
export type SlotStatus = 'pending' | 'held' | 'partial' | 'paid' | 'expired' | 'overflow';
export type Channel = 'push' | 'qr' | 'link';

export interface SlotView {
  id: string;
  label: string;
  note: string | null;
  units: number;
  status: SlotStatus;
  dueCents: number;
  paidCents: number;
  remainingCents: number;
  reference: string;
  heldUntil: string | null;
  paidAt: string | null;
  mealsAvailable: number;
}

export interface PoolTotals {
  paidCents: number;
  outstandingCents: number;
  slotsPaid: number;
  slots: number;
  seatsAvailable: number | null;
  seatsPaid: number | null;
  mealsAvailable: number | null;
  mealsServed: number | null;
  refundsPending: number;
}

export interface PoolView {
  id: string;
  kind: PoolKind;
  kindLabel: string;
  title: string;
  description: string | null;
  status: PoolStatus;
  goalCents: number | null;
  capacity: number | null;
  unitPriceCents: number | null;
  holdSeconds: number | null;
  totals: PoolTotals;
  slots: SlotView[];
  createdAt: string;
  completedAt: string | null;
  /** Dedicatoria de la tarjeta colectiva (solo regalo). */
  dedication: string | null;
  lastSequence: number;
}

export interface PoolEvent {
  sequence: number;
  type: string;
  payload: Record<string, unknown>;
  occurredAt: string;
}

export interface PaymentTicket {
  paymentRequestId: string;
  poolId: string;
  channel: 'CODI_QR' | 'CODI_PUSH' | 'LINK';
  slot: { id: string; label: string; units: number; status: SlotStatus; heldUntil: string | null };
  amountCents: number;
  amountLabel: string;
  qrString: string | null;
  codiQrId: string | null;
  phone: string | null;
  paymentUrl: string | null;
  numRef: string;
  expiresAt: string;
}

export interface PaymentStatus {
  paymentRequestId: string;
  poolId: string;
  channel: PaymentTicket['channel'];
  amountCents: number;
  expiresAt: string;
  slot: { id: string; label: string; status: SlotStatus; paidCents: number; remainingCents: number };
}

export interface SlotLink {
  pool: { id: string; kind: PoolKind; title: string; status: PoolStatus };
  slot: SlotView;
}

export interface PoolSummary {
  id: string;
  kind: PoolKind;
  title: string;
  status: PoolStatus;
  createdAt: string;
}

export interface WebhookDelivery {
  deliveryId: string;
  eventType: string;
  outcome: string;
  repeats: number;
  receivedAt: string;
}

export interface PayInput {
  channel: Channel;
  slotId?: string;
  name?: string;
  amount?: number;
  units?: number;
  message?: string;
  phone?: string;
}

export interface OpenPoolInput {
  kind: PoolKind;
  title: string;
  description?: string;
  total?: number;
  goal?: number;
  seats?: number;
  price?: number;
  holdMinutes?: number;
  people?: { name: string; amount?: number }[];
  invoices?: { folio: string; customer?: string; amount: number }[];
}

/** Propuesta del agente: la forma de POST /api/pools, más la vista previa de los cupos. */
export interface Proposal extends OpenPoolInput {
  preview?: { name: string; amount: number }[];
}

export interface AgentTurn {
  role: 'user' | 'assistant';
  text: string;
}

export interface AgentResult {
  reply: string;
  proposal: Proposal | null;
  steps: { tool: string; ok: boolean; summary: string }[];
  source: 'muse' | 'scripted';
  fellBack: boolean;
}

export interface AssistInput {
  text?: string;
  photo?: string;
  history?: AgentTurn[];
}

export class ApiError extends Error {
  constructor(
    public readonly status: number,
    message: string,
    public readonly type: string | null = null,
  ) {
    super(message);
  }
}

const TOKEN_KEY = 'cuadra.adminToken';
export const session = {
  token: (): string | null => sessionStorage.getItem(TOKEN_KEY),
  save: (token: string) => {
    sessionStorage.setItem(TOKEN_KEY, token);
  },
  clear: () => {
    sessionStorage.removeItem(TOKEN_KEY);
  },
};

interface ErrorBody {
  error?: string;
  message?: string;
  type?: string;
  errors?: Record<string, string[]>;
}

async function call<T>(method: string, path: string, body?: unknown, admin = false): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  const token = admin ? session.token() : null;
  if (token) headers['Authorization'] = `Bearer ${token}`;
  const init: RequestInit = { method, headers };
  if (body !== undefined) init.body = JSON.stringify(body);
  const res = await fetch(`/api${path}`, init);
  const data = (await res.json().catch(() => ({}))) as ErrorBody;
  if (!res.ok) throw new ApiError(res.status, errorMessage(res.status, data), data.type ?? null);
  return data as T;
}

/** El primer error de validación es más útil que «The given data was invalid». */
export function errorMessage(status: number, data: ErrorBody): string {
  const firstField = data.errors ? Object.values(data.errors)[0]?.[0] : undefined;
  if (data.error) return data.error;
  if (firstField) return firstField;
  if (status === 429) return 'Demasiados intentos seguidos. Espera un momento y vuelve a intentar.';
  if (status === 404) return 'No encontramos esa bolsa.';
  if (status === 401) return 'El token del organizador no es válido.';
  if (status >= 500) return 'El servidor tuvo un problema. Intenta de nuevo.';
  return data.message ?? 'No se pudo completar la acción.';
}

const id = (value: string) => encodeURIComponent(value);

export const api = {
  pool: (poolId: string) => call<PoolView>('GET', `/pools/${id(poolId)}`),
  events: (poolId: string, after: number) =>
    call<{ events: PoolEvent[] }>('GET', `/pools/${id(poolId)}/events?after=${after}`),
  slot: (poolId: string, slotId: string) => call<SlotLink>('GET', `/pools/${id(poolId)}/slots/${id(slotId)}`),
  pay: (poolId: string, input: PayInput) => call<PaymentTicket>('POST', `/pools/${id(poolId)}/payments`, input),
  payment: (paymentRequestId: string) => call<PaymentStatus>('GET', `/payments/${id(paymentRequestId)}`),
  simulatePayment: (paymentRequestId: string, amount?: number) =>
    call<{ queued: boolean }>('POST', '/simulator/payments', { paymentRequestId, ...(amount ? { amount } : {}) }),

  // Organizador (Bearer ADMIN_TOKEN)
  pools: () => call<{ pools: PoolSummary[] }>('GET', '/pools', undefined, true),
  organizerPool: (poolId: string) => call<PoolView>('GET', `/pools/${id(poolId)}/admin`, undefined, true),
  open: (input: OpenPoolInput) => call<PoolView>('POST', '/pools', input, true),
  close: (poolId: string) => call<PoolView>('POST', `/pools/${id(poolId)}/close`, {}, true),
  addInvoice: (poolId: string, input: { folio: string; customer?: string; amount: number }) =>
    call<{ slotId: string; reference: string }>('POST', `/pools/${id(poolId)}/invoices`, input, true),
  serveMeal: (poolId: string) =>
    call<{ sponsor: string; message: string | null; mealsAvailable: number }>(
      'POST',
      `/pools/${id(poolId)}/meals/serve`,
      {},
      true,
    ),
  assist: (input: AssistInput) => call<AgentResult>('POST', '/agent/assist', input, true),
  draftDedication: (poolId: string) =>
    call<{ text: string; source: 'muse' | 'scripted'; fellBack: boolean }>('POST', `/pools/${id(poolId)}/dedication/draft`, {}, true),
  dedicate: (poolId: string, text: string) => call<{ dedication: string }>('PUT', `/pools/${id(poolId)}/dedication`, { text }, true),
  reconcile: () => call<Record<string, number>>('POST', '/operator/reconcile', {}, true),
  webhooks: (poolId?: string) =>
    call<{ deliveries: WebhookDelivery[] }>(
      'GET',
      `/operator/webhooks${poolId ? `?pool=${id(poolId)}` : ''}`,
      undefined,
      true,
    ),
  health: () =>
    call<{ mode: 'live' | 'simulator'; pey: { ok: boolean | null; message: string | null; at: string | null } | null }>(
      'GET',
      '/operator/health',
      undefined,
      true,
    ),
};

/** Ligas de las pantallas de una bolsa. */
export const links = {
  pool: (poolId: string) => `/b/${id(poolId)}`,
  slot: (poolId: string, slotId: string) => `/b/${id(poolId)}/c/${id(slotId)}`,
  table: (poolId: string) => `/mesa/${id(poolId)}`,
  counter: (poolId: string) => `/mostrador/${id(poolId)}`,
  card: (poolId: string) => `/b/${id(poolId)}/tarjeta`,
  organizer: (poolId: string) => `/organizar?bolsa=${id(poolId)}`,
};
