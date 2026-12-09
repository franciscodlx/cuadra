# Cambios

Formato: [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/). Commits: Conventional Commits.

## [1.2.0] — 2026-12-09 · Diagnóstico de la cuenta de Pey

### Agregado
- `cuadra:pey-doctor` y `diagnosis` en `/api/operator/health`: qué le falta a la cuenta de Pey (key rechazada, sin
  cuenta de pago vinculada, CoDi en registro o rechazado por Banxico), solo con consultas de lectura (ADR 0013).
- Panel «Tu cuenta de Pey» en el organizador con los pasos del portal y «Revisar otra vez».
- `PEY_BANK_ACCOUNT_ID` (opcional) para leer el estado CoDi de la cuenta bancaria.

### Corregido
- Una key sin cuenta de pago («has no payment methods enabled» o «Missing bankAccountId or stripeAccountId») ya no se
  muestra como «El banco rechazó el cobro»: la persona lee que la bolsa aún no puede recibir pagos y que no se cobró nada.
- Las pruebas ya no dependen de `PEY_CODI` en el `.env` local.

## [1.1.0] — 2026-12-09 · Cobro con tarjeta mientras Pey activa CoDi

### Agregado
- `PEY_CODI` (`auto` · `on` · `off`): sin CoDi en la cuenta de Pey, el celular ofrece solo tarjeta. En `auto` se
  detecta al primer rechazo y se vuelve a probar CoDi cada 10 min (`PEY_CODI_RECHECK_SECONDS`) (ADR 0012).
- `codi` en `/healthz` y en `/api/operator/health`; aviso en el organizador.
- Prueba E2E de punta a punta del pago con tarjeta, con axe.

### Cambiado
- Con CoDi apagado, un cobro CoDi se rechaza antes de apartar el lugar y sin llamar a Pey.
- Si el servidor responde `CODI_NOT_ENABLED`, el celular cambia a tarjeta sin borrar lo escrito y dice que no se
  cobró nada (antes solo mostraba el error).

## [1.0.0] — 2026-12-09 · Versión para la demo del Hackatón México 2026

Seis iteraciones, cada una con pruebas, ADR y su commit.

### Agregado
- **Núcleo** (`151511a`): un motor para los casos 16–20. Es la bolsa con cupos que se confirman al pagar: cuenta
  entre varios, regalo colectivo, taller con lugares, facturas y comidas patrocinadas. Confirmación con Pey,
  idempotencia en 3 capas, conciliación, apartados con pago tardío «por devolver», simulador de Pey y demo de consola
  (ADR 0001–0006).
- **Pantallas** (`95e791c`): organizador, bolsa en el celular, pantalla de mesa con QR y mostrador. La «cuadrícula» se
  llena en vivo con Reverb y bitácora de respaldo, con CSP y WCAG 2.2 AA (ADR 0007).
- **Muse como agente** (`5be963a`): propone bolsas desde texto o desde la foto del ticket, con herramientas que solo
  leen o calculan. Agrega la tarjeta colectiva del regalo y evals deterministas (ADR 0008).
- **Infraestructura** (`12d225d`): imagen FrankenPHP con 4 roles, Reverb detrás de Caddy, `cuadra:preflight`, smoke,
  despliegue en nitro-lab y CI del hub (ADR 0009).
- **Conciliación inteligente** (`983a63a`): pagos sin dueño con sugerencias (reglas y Muse) aprobadas por una persona,
  conciliación automática por referencia, facturas desde CSV de Excel, devoluciones registradas y reporte de cierre
  (ADR 0010).
- **Ensayo general**: `cuadra:audit`, prueba de carga con k6 sobre la imagen de producción y guion de la demo con
  plan B (ADR 0011, `docs/DEMO.md`).

### Corregido
- `12d225d`: dentro de los contenedores, el simulador entregaba los avisos a `APP_URL`. Ahora los entrega por la red
  interna (`PEY_SIMULATOR_WEBHOOK_URL`).
- `983a63a`: un pago confirmado sin cobro quedaba solo como `unmatched`, fuera de toda pantalla. Ahora va a «Pagos por
  revisar».

### Verificado con servicios reales
- Muse (2026-12-09): agente 14/14 en sus evals, foto de ticket ($627 → 3 × $209) y conciliación 12/12.

### Pendiente fuera del código
- Publicar la ruta `cuadra.franciscodlx.dev` en el túnel de Cloudflare y desplegar en nitro-lab.
- API key de Pey propia de Cuadra, el `whsec_` del webhook y el ensayo con un cargo real de $1.
