# ADR 0009 — Despliegue: una imagen FrankenPHP, cuatro roles, detrás del túnel del homelab

- Estado: aceptada · 2026-12-09

## Contexto

Cuadra tiene que estar en un dominio público con HTTPS para que Pey le entregue los avisos del banco y para que los
celulares abran la bolsa. Es una sola instancia para la hackatón, en el homelab nitro-lab, igual que Arranca, Prende y
Telón (ADR 0013 de Telón), con dinero real en juego: arrancar con una configuración incompleta no es opción.

## Decisión

- **Una imagen** (`Dockerfile`, multi-etapa: Vite → Composer sin dev → `dunglas/frankenphp` PHP 8.4, usuario sin
  privilegios, opcache sin revalidar). El mismo binario corre cuatro servicios en `deploy/compose.yaml`: `web`
  (FrankenPHP/Caddy), `worker` (cola en base), `scheduler` (apartados vencidos cada 5 s, conciliación cada 30 s) y
  `reverb`.
- **Un solo puerto público**, `127.0.0.1:7280`: Caddy sirve Laravel y hace proxy de `/app/*` (WebSocket de las
  pantallas) a Reverb. La API de eventos de Reverb (`/apps/*`) no se publica; Laravel le habla por la red interna.
  `REVERB_ALLOWED_ORIGINS` limita el origen del WebSocket.
- **Topes en el borde:** `/webhooks/*` ≤ 64 KB (además del límite de la app, ADR 0005) y `/api/agent/*` ≤ 6 MB (la foto
  del ticket, ADR 0008). `post_max_size = 8M` y `max_execution_time = 90` (un pedido al agente son varias rondas con
  Muse; Cloudflare corta a los 100 s).
- **Arranque seguro:** `cuadra:preflight` corre antes de migrar y **falla** si `ADMIN_TOKEN` tiene menos de 16
  caracteres o `PEY_MODE` no es `simulator|live`; en live, además, si falta `PEY_API_KEY`, si el secreto no empieza
  con `whsec_`, si `APP_URL` no es https o si se apagó la confirmación con Pey (ADR 0002). Sin `MODEL_API_KEY` solo
  avisa: el agente tiene respaldo guionado. Nunca imprime valores. Reverb, cola y scheduler esperan a `web` sana.
- **El simulador entrega sus avisos por la red interna** (`PEY_SIMULATOR_WEBHOOK_URL=http://web:7280/webhooks/pey`).
  Lo encontró la prueba local de la imagen: con `APP_URL` público, el worker salía a Internet y regresaba por
  Cloudflare (o, en local, no llegaba nunca). Si un aviso no se entrega, el job lo registra y la conciliación lo
  encuentra: nada se pierde.
- **SQLite en un volumen** compartido (mismo host; WAL + `BEGIN IMMEDIATE`). `trustProxies('*')` (el contenedor solo
  escucha en 127.0.0.1) para que los límites vean la IP real.
- `deploy/deploy.sh` copia las fuentes y construye en nitro-lab (la primera vez crea un `.env` en simulador con secretos
  nuevos); `deploy/smoke.sh` verifica sin mover dinero. La ruta del túnel se publica en el panel de Cloudflare.

## Consecuencias

- Una sola instancia: suficiente para una demo y un negocio pequeño. Escalar = Postgres + Redis +
  `REVERB_SCALING_ENABLED`, sin tocar dominio ni aplicación.
- La imagen se probó en local con el mismo compose (puertos sobrescribibles `CUADRA_PORT`, `CUADRA_PUBLIC_*`): smoke en
  verde y un cobro simulado que actualiza la pantalla de mesa por WebSocket a través de Caddy.
- CI en el hub `ci/github-franciscodlx` (`callers/cuadra`): PHP, web, E2E con Reverb, imagen + preflight negativo y
  gitleaks, empezando en `allow-failure` como el resto del hub.
