// k6: un día pesado de Cuadra. Modelo abierto (tasa constante de llegadas): si el sistema se atora, se ve
// como latencia e iteraciones perdidas, no como «menos carga».
//   - abonos:   200 facturas reciben abonos de $1 por QR; el «banco» entrega cada aviso 2 veces (reintento)
//   - taller:   muchas personas apartan el mismo taller de SEATS lugares y pagan; 3 entregas por cargo.
//               Cuando se llena, «sin lugares» (422) es la respuesta correcta.
//   - sinDueno: pagos con un QR que Cuadra no emitió (la mitad con referencia válida → se concilian solos)
//   - publico:  celulares y la pantalla de mesa sin WebSocket, sondeando cada 2 s
import http from 'k6/http';
import exec from 'k6/execution';
import { check, sleep } from 'k6';

const BASE = __ENV.BASE || 'http://web:7280';
const TOKEN = __ENV.TOKEN;
const DURATION = __ENV.DURATION || '30s';
const json = { headers: { 'Content-Type': 'application/json', Accept: 'application/json' } };
const admin = { headers: { ...json.headers, Authorization: `Bearer ${TOKEN}` } };

export const options = {
  scenarios: {
    abonos: { executor: 'constant-arrival-rate', rate: Number(__ENV.RATE || 10), timeUnit: '1s', duration: DURATION, preAllocatedVUs: 30, maxVUs: 100, exec: 'abonar' },
    taller: { executor: 'constant-arrival-rate', rate: Number(__ENV.SEAT_RATE || 5), timeUnit: '1s', duration: DURATION, preAllocatedVUs: 20, maxVUs: 60, exec: 'apartar' },
    sinDueno: { executor: 'constant-arrival-rate', rate: Number(__ENV.STRAY_RATE || 1), timeUnit: '1s', duration: DURATION, preAllocatedVUs: 5, maxVUs: 20, exec: 'pagarSinCobro' },
    publico: { executor: 'constant-vus', vus: Number(__ENV.VUS || 150), duration: DURATION, exec: 'mirar' },
  },
  thresholds: {
    http_req_failed: ['rate<0.01'],
    'http_req_duration{grupo:lectura}': ['p(95)<300'],
    'http_req_duration{grupo:cobro}': ['p(95)<500'],
    'http_req_duration{grupo:pago}': ['p(95)<500'],
    checks: ['rate>0.99'],
  },
  summaryTrendStats: ['avg', 'p(50)', 'p(95)', 'p(99)', 'max'],
};

// «sin lugares» es la respuesta esperada cuando el taller se llena: no cuenta como falla HTTP.
http.setResponseCallback(http.expectedStatuses({ min: 200, max: 399 }, 422));

export function setup() {
  const invoices = Array.from({ length: 200 }, (_, i) => ({ folio: `C-${i + 1}`, customer: `Cliente ${i + 1}`, amount: 100000 }));
  const cobranza = http.post(`${BASE}/api/pools`, JSON.stringify({ kind: 'invoices', title: 'Cobranza de carga', invoices }), admin);
  if (cobranza.status !== 201) throw new Error(`no se abrió la cobranza: ${cobranza.status} ${cobranza.body}`);
  const taller = http.post(`${BASE}/api/pools`, JSON.stringify({ kind: 'workshop', title: 'Taller lleno', seats: Number(__ENV.SEATS || 30), price: 350, holdMinutes: 10 }), admin);
  if (taller.status !== 201) throw new Error(`no se abrió el taller: ${taller.status} ${taller.body}`);
  const c = cobranza.json();
  // Un QR por factura (el mismo QR se reutiliza mientras no cambie lo que falta).
  const slots = c.slots.map((s) => ({ id: s.id, reference: s.reference }));
  return { cobranzaId: c.id, tallerId: taller.json('id'), slots };
}

export function abonar(d) {
  const slot = d.slots[exec.scenario.iterationInTest % d.slots.length];
  const ticket = http.post(`${BASE}/api/pools/${d.cobranzaId}/payments`, JSON.stringify({ channel: 'qr', slotId: slot.id }), { ...json, tags: { grupo: 'cobro' } });
  if (!check(ticket, { 'cobro emitido': (r) => r.status === 201 })) return;
  const paid = http.post(`${BASE}/api/simulator/payments`, JSON.stringify({ paymentRequestId: ticket.json('paymentRequestId'), amount: 1, deliveries: 2 }), { ...json, tags: { grupo: 'pago' } });
  check(paid, { 'abono aceptado': (r) => r.status === 202 });
}

export function apartar(d) {
  const ticket = http.post(`${BASE}/api/pools/${d.tallerId}/payments`, JSON.stringify({ channel: 'qr', name: `P${exec.scenario.iterationInTest}`, units: 1 }), { ...json, tags: { grupo: 'cobro' } });
  check(ticket, { 'lugar apartado o «sin lugares»': (r) => r.status === 201 || r.status === 422 });
  if (ticket.status !== 201) return;
  const paid = http.post(`${BASE}/api/simulator/payments`, JSON.stringify({ paymentRequestId: ticket.json('paymentRequestId'), deliveries: 3 }), { ...json, tags: { grupo: 'pago' } });
  check(paid, { 'pago del lugar aceptado': (r) => r.status === 202 });
}

export function pagarSinCobro(d) {
  const i = exec.scenario.iterationInTest;
  const body = i % 2 === 0
    ? { amount: 1, concept: 'abono', numRef: d.slots[i % d.slots.length].reference }
    : { amount: 77, concept: `pago ${i}` };
  const res = http.post(`${BASE}/api/simulator/deposits`, JSON.stringify(body), { ...admin, tags: { grupo: 'pago' } });
  check(res, { 'pago sin cobro aceptado': (r) => r.status === 202 });
}

export function mirar(d) {
  const poolId = Math.random() < 0.5 ? d.cobranzaId : d.tallerId;
  const view = http.get(`${BASE}/api/pools/${poolId}`, { tags: { grupo: 'lectura' } });
  check(view, { 'vista ok': (r) => r.status === 200 });
  const after = view.status === 200 ? view.json('lastSequence') : 0;
  const events = http.get(`${BASE}/api/pools/${poolId}/events?after=${Math.max(0, after - 20)}`, { tags: { grupo: 'lectura' } });
  check(events, { 'bitácora ok': (r) => r.status === 200 });
  sleep(2);
}
