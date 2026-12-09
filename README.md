# Cuadra — las cuentas cuadran solas

> Hackatón México 2026 · reto **«Coordinación y control para negocios»** — cuentas compartidas, conciliación y cupos
> que se confirman al pagar. Los cinco casos (16–20) con **un solo motor**, pagos **CoDi** por la API de **Pey** y
> **Muse (Meta)** como agente (iteración 3).

Una **bolsa** se reparte en **cupos**. Cada cupo es de alguien **solo cuando su pago se confirma en el servidor**, y
ningún cargo se cumple dos veces aunque el banco avise tres veces, avise tarde o no avise.

| Caso | Bolsa | Ejemplo |
|---|---|---|
| 16 · Cuenta entre varias personas | `split` | La cena de $1,234.50 entre Ana, Beto y Caro: cada quien paga su parte desde su celular |
| 17 · Regalo colectivo | `gift` | Bici para la maestra Rosa: meta $500, cada quien aporta lo que quiere con un mensaje |
| 18 · Taller con lugares pagados | `workshop` | Cerámica, 12 lugares: tu lugar se aparta 10 min y es tuyo al pagar; si vence, se libera |
| 19 · Facturas que se concilian solas | `invoices` | Cobranza de diciembre: cada factura con su referencia; abonos y pagos se marcan solos |
| 20 · Comidas patrocinadas | `meals` | Comedor: alguien paga 2 comidas y el mostrador las sirve a quien las necesita |

```
 celular ─ elige su cupo ─▶ POST /api/pools/{id}/payments ─▶ Pey (QR · notificación · liga con tarjeta)
                                                                │ el banco paga
 /webhooks/pey ◀── aviso firmado (Standard Webhooks) ───────────┘
   │ verifica firma · bandeja por webhook-id · GET /transaction en Pey · libro por transactionId
   └─▶ Pool::applyPayment ─▶ cupo confirmado (o «por devolver» si ya no había lugar) ─▶ bitácora + tiempo real
 scheduler: conciliación cada 30 s (avisos perdidos) · apartados vencidos cada 5 s
```

## Cómo empezar (≤ 2 min, sin dinero real)

Requisitos: PHP 8.4, Composer, Node 22.

```bash
composer install && npm install && npx husky    # .npmrc tiene ignore-scripts: husky se activa a mano
cp .env.example .env && php artisan key:generate   # (ya existe en esta máquina)
php artisan migrate
composer demo        # los cinco casos en consola con el simulador de Pey
composer dev         # app :7280 + cola + scheduler + Reverb :7282 + Vite :7281
```

Abre http://localhost:7280/organizar (token: `ADMIN_TOKEN` de tu `.env`), abre una bolsa y usa sus pantallas:

| Pantalla | Ruta | Para quién |
|---|---|---|
| Organizador | `/organizar` | Abrir bolsas, ver cupos en vivo, ligas personales, «por devolver», avisos del banco, conciliar, cerrar |
| La bolsa | `/b/{id}` · `/b/{id}/c/{cupo}` | El celular de cada quien: elige su parte, paga (notificación, QR o tarjeta) y ve «¡Quedó!» |
| Mesa / salón | `/mesa/{id}` | Tele o laptop: QR para entrar a la bolsa y la cuadrícula llenándose en vivo |
| Mostrador | `/mostrador/{id}` | Caso 20: «Servir una comida» solo si hay comidas pagadas; dice quién invitó |

En modo simulador cada cobro trae el botón **«Simular pago del banco (demo)»**: manda el aviso firmado al webhook real.

`composer demo` muestra: avisos duplicados que no cuentan doble, un aviso perdido que encuentra la conciliación, un
pago tardío en el taller que queda «por devolver» (nunca un lugar de más), abonos a una factura y el mostrador sirviendo
solo comidas pagadas.

## Dónde va tu API key de Pey

En el archivo **`.env` de la raíz de este repo** (`~/Dev/hackathon/cuadra/.env`, ignorado por git; nunca en el código
ni en el chat). Ábrelo con tu editor y llena:

| Variable | De dónde sale |
|---|---|
| `PEY_API_KEY` | Portal de Pey → API keys. **Usa una key propia para Cuadra**: Pey permite un webhook por key, y Arranca, Prende y Telón ya tienen la suya. |
| `PEY_WEBHOOK_SECRET` | El `whsec_…` que Pey muestra **una sola vez** al registrar el webhook `https://cuadra.franciscodlx.dev/webhooks/pey`. |
| `PEY_MODE` | `simulator` (por defecto) o `live`. **`live` cobra dinero real**: Pey no tiene sandbox. |
| `ADMIN_TOKEN` | Token del organizador (ya generado en tu `.env` local). |
| `MODEL_API_KEY` | Meta Model API para Muse (iteración 3). La misma de tus proyectos `muse/`. |

En el homelab el `.env` vive en `~/cuadra/.env` del servidor con permisos `600`: `deploy/deploy.sh --sync-env` copia
el tuyo sin imprimirlo. Guía completa (túnel, webhook, pasar a live, ensayo de $1): [`docs/DESPLIEGUE.md`](docs/DESPLIEGUE.md).

## Probar por la API

```bash
TOKEN=$(grep ^ADMIN_TOKEN= .env | cut -d= -f2)
curl -sX POST localhost:7280/api/pools -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"kind":"workshop","title":"Taller de cerámica","seats":12,"price":350}'
curl -sX POST localhost:7280/api/pools/<poolId>/payments -H 'Content-Type: application/json' \
  -d '{"channel":"qr","name":"Tere","units":1}'
curl -sX POST localhost:7280/api/simulator/payments -H 'Content-Type: application/json' \
  -d '{"paymentRequestId":"<paymentRequestId>","deliveries":3}'
curl -s localhost:7280/api/payments/<paymentRequestId>        # slot.status = paid
```

## API

| Método | Ruta | Quién | Qué |
|---|---|---|---|
| `POST` | `/api/pools` | organizador | Abre una bolsa (`kind`: `split`, `gift`, `workshop`, `invoices`, `meals`); montos en pesos |
| `GET` | `/api/pools` | organizador | Bolsas recientes |
| `GET` | `/api/pools/{id}` | público | Vista pública (cuida la privacidad: en una cobranza no muestra facturas) + `lastSequence` |
| `GET` | `/api/pools/{id}/admin` | organizador | Vista completa (notas, cupos sin pagar, «por devolver») |
| `GET` | `/api/pools/{id}/slots/{slotId}` | quien tiene la liga | Un cupo: la liga personal de una factura o de una parte |
| `GET` | `/api/pools/{id}/events?after=N` | público | Bitácora de hechos para ponerse al día |
| `POST` | `/api/pools/{id}/payments` | público | Emite el cobro: `{"channel":"qr\|push\|link","slotId"}` o, sin `slotId`, `name` + `amount` (regalo) / `units` (taller, comidas) |
| `GET` | `/api/payments/{id}` | público | ¿Ya quedó mi pago? (estado del cupo) |
| `POST` | `/api/pools/{id}/close` | organizador | Cierra la bolsa (los pagos ya hechos se siguen registrando) |
| `POST` | `/api/pools/{id}/invoices` | organizador | Agrega una factura con su referencia |
| `POST` | `/api/pools/{id}/meals/serve` | organizador (mostrador) | Sirve una comida patrocinada ya pagada |
| `POST` | `/api/agent/assist` | organizador | Muse: `{"text", "photo"?: "data:image/...", "history"?}` → respuesta + **propuesta** (forma de `POST /api/pools`) + pasos. No crea nada |
| `POST` | `/api/pools/{id}/dedication/draft` | organizador | Muse propone la dedicatoria de la tarjeta (regalo) con los mensajes ya pagados. No la guarda |
| `PUT` | `/api/pools/{id}/dedication` | organizador | Guarda la dedicatoria confirmada (`{"text"}`) |
| `POST` | `/api/operator/reconcile` | organizador | «Conciliar ahora» contra Pey |
| `GET` | `/api/operator/webhooks` | organizador | Avisos del banco: resultado y repeticiones |
| `GET` | `/api/operator/health` | organizador | Modo (simulador/live) y último estado de Pey (p. ej. CoDi sin activar) |
| `POST` | `/webhooks/pey` | Pey | Aviso firmado (Standard Webhooks): `codi.qr.payment_received`, `codi.pn.payment_received`, `payment_link.status_updated` |
| `POST` | `/api/simulator/payments` | solo simulador | «Paga» un cobro: `ref` o `paymentRequestId`; `deliveries` 0 = aviso perdido, >1 = duplicados; `amount` = abono |
| `GET` | `/api/strays` | organizador | Pagos por revisar (con sugerencias por reglas) y resueltos recientes |
| `POST` | `/api/strays/{id}/suggest` | organizador | Muse ordena cupos reales para ese pago (si falla, reglas) |
| `POST` | `/api/strays/{id}/assign` · `/dismiss` | organizador | Asignarlo a un cupo `{poolId, slotId}` o descartarlo `{note}` |
| `POST` | `/api/invoices/parse` | organizador | Vista previa de un CSV de facturas `{csv}` (no escribe) |
| `POST` | `/api/pools/{id}/invoices/import` | organizador | Agrega las facturas revisadas `{rows}`; salta folios repetidos |
| `POST` | `/api/pools/{id}/slots/{slotId}/refund` | organizador | Marca como devuelto lo que sobraba de un cupo |
| `GET` | `/api/pools/{id}/report` · `/report.csv` | organizador | Reporte de cierre (banco = cupos) en JSON o CSV |
| `POST` | `/api/simulator/deposits` | organizador, solo simulador | Un pago con un QR que Cuadra no emitió `{amount, concept?, numRef?}` |

## Calidad

```bash
composer check      # Pint + PHPStan nivel 8 + Pest (unit, feature y arquitectura)
npm run check       # lo anterior + tsc + Vitest
npm run e2e         # Playwright: app real + Reverb + simulador (escritorio y celular), axe WCAG 2.2 AA
```

- **213 pruebas** Pest: dominio de los cinco casos (reparto al centavo, metas, cupo del taller, abonos, comidas),
  firma Standard Webhooks con el vector oficial, contrato de Pey (`Http::fake`), flujo webhook → cupo, duplicados por
  `webhook-id` y por `transactionId`, Pey sin confirmar (503), metadata alterada, aviso perdido + conciliación,
  pago tardío sin lugar, privacidad de la cobranza, límites, pantallas + CSP, **el agente** (contrato de Muse con
  herramientas y foto, autocorrección, rondas acotadas, respaldo sin red, nada se crea), tarjeta colectiva, **evals**, `cuadra:preflight` (sin imprimir secretos), **conciliación** (pagos sin dueño, conciliación sola por
  referencia, metadata alterada, Muse con `Http::fake` e intento de inyección en el concepto, CSV de Excel, reporte que
  detecta descuadres, CSV sin fórmulas) y
  **reglas de arquitectura**.
- **24 pruebas** Vitest: la cuadrícula de cada caso, avisos en palabras, resultado de un cobro, listas pegadas
  (personas y facturas), borrador del agente, reducción de la foto, CSV en Windows-1252, formatos.
- **58 E2E** Playwright (escritorio + Pixel 7): los cinco casos de punta a punta en el navegador, apartado del taller y
  «sin lugares», mesa en vivo por Reverb, mostrador, liga personal de factura con abono, teclado, CSP, token inválido,
  Muse (borrador → abrir, preguntas, ajustar en el formulario, foto del ticket), tarjeta colectiva, **pagos por revisar** (asignar
  con la sugerencia, conciliación sola, descartar con nota), CSV de Excel, cierre con devolución y descarga, y **axe sin
  violaciones** en claro y oscuro.
- **Evals del agente** (`evals/agent.json`, 14 casos, sin LLM-juez): `php artisan cuadra:evals` (guionado, gate al
  100 % dentro de Pest) · `php artisan cuadra:evals --model=muse --min=0.85` (Muse real: cuesta).
- **Evals de la conciliación** (`evals/matcher.json`, 12 casos): `php artisan cuadra:evals-conciliacion` (reglas, gate
  al 100 %) · `--model=muse` (Muse real 12/12).
- **Imagen de producción** probada en local: `docker compose` de `deploy/` con los 4 roles, `deploy/smoke.sh` en
  verde (salud, pantallas, assets, webhook 401, rutas vivas, WebSocket por Caddy, CSP) y un cobro simulado de punta
  a punta con la mesa actualizándose por Reverb.
- **CI** (`.github/workflows/ci.yml`, stub del hub `ci/github-franciscodlx`): PHP, web, E2E, imagen + preflight que
  rechaza live sin llaves, gitleaks.
- **Carga y auditoría**: `deploy/load/run.sh` (imagen de producción + k6, puerto 7286; `RATE`, `SEAT_RATE`, `VUS`,
  `DURATION`) y `php artisan cuadra:audit` (ver ADR 0011).
- Husky: `commit-msg` → commitlint (Conventional Commits en español) · `pre-commit` → lint-staged (Pint) + `npm run check`.

## Arquitectura

Laravel 13 + PHP 8.4 con arquitectura limpia: [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md). Decisiones en
[`docs/adr/`](docs/adr/).

## Roadmap por iteraciones

1. ✅ **Núcleo** — bolsa con cupos para los cinco casos, Pey (QR, notificación, liga con tarjeta), confirmación en el
   servidor, idempotencia en tres capas, conciliación, apartados del taller con pago tardío «por devolver», simulador,
   demo de consola, 108 pruebas. ADR 0001–0006.
2. ✅ **Pantallas accesibles** — React + TS: organizador (abrir bolsas pegando listas, panel en vivo, ligas personales,
   «por devolver», avisos del banco por bolsa), la bolsa en el celular (`/b/{id}`: elige tu parte, paga con
   notificación, QR o tarjeta, «¡Quedó!» solo con el cupo confirmado), pantalla de mesa con QR y cuadrícula en vivo,
   mostrador de comidas. Reverb + bitácora + sondeo de respaldo, CSP. Vitest + Playwright + axe (WCAG 2.2 AA). ADR 0007.
3. ✅ **Muse como agente** — el organizador describe la bolsa en lenguaje natural o le toma **foto al ticket** (visión) y
   Muse, con **herramientas** (tool calling) que llaman a los mismos casos de uso, propone la bolsa; nada se crea ni se
   cobra sin confirmación humana. Tarjeta colectiva del regalo con los mensajes. Evals deterministas.
4. ✅ **Infra** — una imagen FrankenPHP con 4 roles (web, worker, scheduler, Reverb detrás de Caddy en un solo puerto),
   despliegue en el homelab nitro-lab (`cuadra.franciscodlx.dev`, túnel de Cloudflare), `cuadra:preflight`, smoke sin
   dinero, avisos del simulador por la red interna, CI del hub `ci/`. ADR 0009, [`docs/DESPLIEGUE.md`](docs/DESPLIEGUE.md).
5. ✅ **Conciliación inteligente** — los pagos confirmados que no casan con un cobro ya no se pierden: se concilian solos
   si su referencia identifica un cupo, o quedan en **«Pagos por revisar»** con sugerencias (reglas sin costo y Muse,
   que solo elige entre cupos reales) que quien organiza confirma. Facturas desde CSV de Excel con vista previa,
   devoluciones marcadas y **reporte de cierre** que comprueba banco = cupos (CSV). ADR 0010.
6. ✅ **Ensayo general** — `cuadra:audit` (banco ↔ libro ↔ cupos, sin pasar por el dominio), carga con k6 sobre la
   imagen de producción (60 s: 30,275 peticiones, 2,672 pagos, 2,461 avisos repetidos, 0 errores, ningún lugar de más),
   guion de la demo con plan B ([`docs/DEMO.md`](docs/DEMO.md)). ADR 0011. Desplegado en live en
   `cuadra.franciscodlx.dev`.
7. ✅ **Cobro sin CoDi** — mientras Pey no active CoDi en la cuenta, Cuadra cobra con tarjeta (liga de Pey) sin
   que nadie lo note como error: `PEY_CODI=auto|on|off`, detección al primer rechazo con reintento cada 10 min, nada
   se aparta si CoDi no está, el celular cambia a tarjeta sin perder lo escrito, aviso al organizador y `codi` en
   `/healthz`. ADR 0012.
8. ✅ **Diagnóstico de Pey** — qué le falta a la cuenta para cobrar, sin crear nada en Pey: cada método se juzga por
   sus propios cobros, `cuadra:pey-doctor`, panel «Tu cuenta de Pey» en el organizador con los pasos del portal
   (Finanzas → cuenta «stripe»/«codi», Desarrollador → vincularla a la key) y mensaje claro para quien paga. ADR 0013.
   Falta lo externo: vincular una cuenta de pago a la key y el cargo real.

Puertos reservados: 7280 (app), 7281 (Vite), 7282 (Reverb local), 7286 (prueba de carga), 7288 (Reverb E2E), 7289 (E2E).
