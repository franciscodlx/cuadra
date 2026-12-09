# Arquitectura de Cuadra

## Capas

```
app/Domain          Pool (agregado) · Slot · PaymentRequest · Money · Phone · PoolEvent      ← PHP puro
app/Application     Casos de uso + puertos (interfaces)                                       ← solo conoce Domain
app/Application/Agent  Herramientas del agente (solo leen o calculan), PoolDraft, SplitCalculator, prompt
app/Infrastructure  Db* (query builder) · Pey (HTTP real, simulador, firma) · Muse (agente, tarjeta) · Agent (guionado) · eventos
app/Http            Controladores delgados, FormRequests (pesos → Money), middleware del organizador
app/Console         cuadra:demo · cuadra:evals
app/Providers       CuadraServiceProvider: única raíz de composición
resources/js        Pantallas React (ADR 0007): pages/ · components/ · lib/ (lógica pura con Vitest)
e2e/                Playwright + axe contra la app real (e2e/serve.sh: simulador + Reverb)
```

`tests/Unit/ArchTest.php` verifica las dependencias hacia adentro, clases finales y `strict_types`.

## El agregado

`Pool` carga y guarda con todos sus cupos (máx. 200) en una transacción `BEGIN IMMEDIATE` (SQLite): las reglas que
cruzan cupos (no apartar más lugares de los que hay, completar la bolsa) se cumplen sin carreras. Los cambios dejan
hechos (`PoolEvent`, catálogo `PoolEventType`) que la aplicación publica después del commit.

| Estado del cupo | Significa |
|---|---|
| `pending` | espera su pago |
| `held` | lugar del taller apartado hasta `heldUntil` |
| `partial` | abono recibido; falta el resto (conserva el lugar) |
| `paid` | cubierto y confirmado |
| `expired` | apartado vencido sin pago (o soltado porque el cobro no se pudo emitir) |
| `overflow` | pagó cuando ya no había lugar: por devolver; no cuenta como dinero de la bolsa |

## Un pago, de punta a punta

1. `RequestPayment`: en una transacción toma el cupo (o lo abre: aportar, apartar, patrocinar); fuera de ella emite el
   cobro en Pey con `metadata = {paymentRequestId, poolId, slotId}` y `numRef` = referencia del cupo. Si Pey falla y
   el cupo era nuevo, lo suelta.
2. El banco paga → Pey avisa a `/webhooks/pey`.
3. `HandlePaymentNotification`: firma → bandeja por `webhook-id` → `GET /transaction/{id}` en Pey → (transacción)
   casar el cobro → `PaymentApplier`.
4. `PaymentApplier`: libro de cargos por `transactionId` (`INSERT OR IGNORE`) → `Pool::applyPayment` → guardar.
5. `AfterCommit`: bitácora `pool_events` (secuencia) + transmisión (`PoolEventBroadcast`, canal `bolsa.{id}`).
6. Red de seguridad: `ReconcilePayments` cada 30 s pregunta a Pey por cobros recientes y entra por el mismo `PaymentApplier`.

## Tareas programadas (`routes/console.php`)

| Tarea | Cada | Qué |
|---|---|---|
| `cuadra:expire-holds` | 5 s | Libera apartados vencidos del taller |
| `cuadra:reconcile-payments` | 30 s | Concilia con Pey los cobros recientes |

## Datos

SQLite (WAL). Fechas en segundos Unix UTC. Tablas: `pools`, `slots`, `payment_requests`, `charges` (libro),
`webhook_deliveries` (bandeja), `pool_events` (bitácora), `sim_*` (solo simulador).

## Pantallas y tiempo real (ADR 0007)

```
PageController ─▶ cuadra.blade.php (#cuadra-boot: página, bolsa, cupo, simulador, Reverb)
                     └─▶ main.tsx ─▶ Home · Organizer · PoolPage · TablePage · CounterPage
usePoolLive(poolId) ── Reverb canal bolsa.{id} ──┐
                    └─ GET /events?after=N (2 s sin WS, 15 s con WS) ─┴─▶ ingest (dedup por secuencia) ─▶ GET vista
PaymentWaiting ── GET /api/payments/{id} cada 1.5 s ─▶ «¡Quedó!» solo con slot.status = paid
```

## Muse como agente (ADR 0008)

```
AskMuse (texto / foto reducida a 1600 px) ─▶ POST /api/agent/assist ─▶ AssistOrganizer
   ┌──────────── ≤ 6 vueltas ────────────┐
   │ AgentModel.respond(system, mensajes, herramientas)    Muse (tool calling + visión) │ ScriptedAgentModel
   │   └─ tool_calls ─▶ PoolTools.run: split_bill · list_pools · pool_status · propose_pool
   │                        propose_pool = PoolDraft (límites) + OpenPool::preview (reglas del dominio, sin guardar)
   └─────────────────────────────────────┘
◀─ { reply, proposal (forma de POST /api/pools), steps, source, fellBack }
Borrador (punteado) ─▶ «Abrir esta bolsa» ─▶ POST /api/pools (el camino de siempre) · o «Ajustarla en el formulario»
Muse falla ─▶ el guionado repite la conversación (las herramientas no escriben: es seguro)
```

## Conciliación inteligente (ADR 0010)

```
Aviso confirmado ─▶ HandlePaymentNotification ─ casa con un cobro ─▶ PaymentApplier (libro por transactionId)
                                              └ no casa ─▶ StrayPaymentRouter
                                                    ├─ referencia única, sin exceder, sin metadata alterada ─▶ PaymentApplier (source=referencia)
                                                    └─ si no ─▶ StrayPayment pendiente («Pagos por revisar»)
Pagos por revisar ─▶ RuleMatcher (reglas, sin costo) · SuggestStrayMatch ─▶ PaymentMatcher (Muse: elige alias c1…c12 de cupos reales)
                 ─▶ quien organiza: «Asignar» ─▶ ResolveStrayPayment ─▶ PaymentApplier (source=a mano) · o «Descartar» con nota
CSV ─▶ InvoiceCsv (vista previa, no escribe) ─▶ ImportInvoices (una transacción, salta repetidos)
GetClosingReport: Σ libro de cargos = Σ pagado en cupos · por devolver / devuelto (Pool::settleRefund) ─▶ JSON o CSV
```

## Despliegue (ADR 0009)

```
Pey / celulares ─https─▶ Cloudflare ─túnel nitro-lab─▶ 127.0.0.1:7280  web (FrankenPHP: cuadra:preflight → migrate → Caddy)
                                                                         ├─ /app/*  → reverb:8080 (WebSocket)
                                                                         ├─ /webhooks/* ≤ 64 KB · /api/agent/* ≤ 6 MB
                                                                         └─ Laravel → /var/lib/cuadra/cuadra.sqlite (volumen)
                                        worker (cola) · scheduler (apartados 5 s, conciliación 30 s) · reverb — misma imagen
Simulador ─▶ http://web:7280/webhooks/pey (red interna; nunca de vuelta por Cloudflare)
```

La infraestructura no agrega capas: `Dockerfile` y `deploy/` solo empaquetan; `cuadra:preflight` es un comando de
consola que lee configuración. La composición sigue en `CuadraServiceProvider`.
