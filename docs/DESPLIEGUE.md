# Despliegue en el homelab (nitro-lab)

```
Público / Pey ──https──▶ Cloudflare (TLS, DNS) ──túnel nitro-lab──▶ cloudflared (host)
                                                        └──▶ 127.0.0.1:7280 → web (FrankenPHP)
                                                                              ├─ /app/* → reverb:8080 (WebSocket)
                                                                              └─ Laravel → /var/lib/cuadra/cuadra.sqlite
                                                             worker · scheduler · reverb (misma imagen)
```

Mismo patrón que Arranca, Prende y Telón: compose propio en `~/cuadra` del servidor, escuchando solo en `127.0.0.1:7280`.
Decisiones en el [ADR 0009](adr/0009-despliegue-frankenphp-en-homelab.md).

## 1. Publicar la ruta en el túnel (una vez, en el panel)

Cloudflare → **Networks → Tunnels → nitro-lab → Routes → Add route → Published application**:

| Campo     | Valor                     |
| --------- | ------------------------- |
| Subdomain | `cuadra`                  |
| Domain    | `franciscodlx.dev`        |
| Service   | `HTTP` · `localhost:7280` |

Los WebSockets pasan por el túnel sin configuración extra.

## 2. Desplegar en modo simulador (sin dinero real)

```bash
deploy/deploy.sh                 # o deploy/deploy.sh franciscodlx@<ip-de-nitro-lab>
deploy/smoke.sh                  # solo lectura: salud, pantallas, assets, webhook, rutas vivas, WebSocket, CSP
```

La primera vez el servidor crea `~/cuadra/.env` en modo simulador con `APP_KEY`, `ADMIN_TOKEN` y llaves de Reverb
nuevas. El token de quien organiza: `ssh franciscodlx@nitro-lab 'grep ADMIN_TOKEN ~/cuadra/.env'`.


Antes de usar el homelab puedes probar la misma imagen en tu Mac (puerto 7380 para no chocar con `composer dev`):

```bash
mkdir -p /tmp/cuadra-stack && git ls-files -co --exclude-standard | tar czf - -T - | (mkdir -p /tmp/cuadra-stack/src && tar xzf - -C /tmp/cuadra-stack/src)
# /tmp/cuadra-stack/.env: APP_KEY, ADMIN_TOKEN, PEY_MODE=simulator, REVERB_APP_ID/KEY/SECRET (como los crea deploy.sh)
cd /tmp/cuadra-stack && CUADRA_PORT=7380 CUADRA_PUBLIC_URL=http://localhost:7380 CUADRA_PUBLIC_HOST=localhost \
  CUADRA_PUBLIC_PORT=7380 CUADRA_PUBLIC_SCHEME=http docker compose -p cuadra-local -f src/deploy/compose.yaml up -d --build
deploy/smoke.sh http://localhost:7380
```

## 3. Muse como agente

En tu `.env` local: `AGENT_MODEL=muse` y `MODEL_API_KEY=…`. Mídelo antes con
`php artisan cuadra:evals --model=muse --min=0.85` (14 pedidos, unas cuantas llamadas a Muse: cuesta poco pero cuesta).
Luego `deploy/deploy.sh --sync-env`. Sin la clave, el preflight solo avisa y contesta el asistente guionado.

## 4. Registrar el webhook en Pey

portal.pey.mx → **Desarrollador** → engrane de la API key **de Cuadra** → **URL del Webhook**:

```
https://cuadra.franciscodlx.dev/webhooks/pey
```

**Crear Secreto de Webhook** → copia el `whsec_…` (Pey lo muestra una sola vez) a tu `.env` como
`PEY_WEBHOOK_SECRET`. Pey permite un webhook por API key: no reutilices la key de Arranca, Prende o Telón.

El mismo webhook recibe CoDi (`codi.qr.payment_received`, `codi.pn.payment_received`) y tarjeta
(`payment_link.status_updated`). Si el portal permite elegir eventos, deja los tres activos.

## 5. Pasar a dinero real

En tu `.env` local: `PEY_MODE=live`, `PEY_API_KEY`, `PEY_WEBHOOK_SECRET`, `ADMIN_TOKEN` (≥ 16 caracteres) y `APP_KEY`.
`APP_URL`, Reverb y la URL interna del simulador los fija `compose.yaml`.

```bash
deploy/deploy.sh --sync-env      # copia tu .env (permisos 600) y redepliega; el preflight valida todo
deploy/smoke.sh
```

Si el preflight falla, `web` no arranca y `deploy.sh` muestra qué falta (sin valores).

## 6. Ensayo con un cargo de $1 (antes de la demo)

1. `deploy/smoke.sh` en verde.
2. `/organizar` → abre una **cuenta entre varias personas** de $2 entre dos (o un taller de 1 lugar a $1).
3. Abre la **pantalla de mesa**, escanea el QR con tu app bancaria y paga $1.
4. En segundos la cuadrícula se llena y el celular dice «¡Quedó!». En el organizador, **Avisos del banco** muestra
   «aplicado». En portal.pey.mx → Webhook Logs: `200`; los reintentos de Pey se cuentan como repetidos, no como pagos.
5. Si el banco cobró pero no llegó el aviso: **Conciliar con Pey** (también corre sola cada 30 s).
6. **Mientras Pey no active CoDi** (ADR 0012): pon `PEY_CODI=off` en el `.env` y corre `deploy/deploy.sh --sync-env`.
   `/healthz` dirá `"codi":"off"` y el celular ofrecerá solo **tarjeta**. El ensayo es el mismo, pero en el paso 3
   escaneas el QR de la mesa con la **cámara**, eliges tu parte y pagas con tarjeta en la página de Pey; al volver, la
   página espera la confirmación del banco. Con `PEY_CODI=auto` Cuadra lo detecta sola al primer rechazo y vuelve a
   probar CoDi cada 10 minutos. Cuando Pey lo active: `PEY_CODI=auto` y `--sync-env`.
7. **Si un cobro falla**, el organizador muestra el panel «Tu cuenta de Pey» con los pasos (ADR 0013). También en el
   servidor: `docker compose -f src/deploy/compose.yaml exec -T web php artisan cuadra:pey-doctor`. Lo más común es
   que la API key no tenga una **cuenta de pago vinculada**:
   - En portal.pey.mx → Finanzas, crea la cuenta «stripe» (tarjeta) y la «codi» (CLABE; Banxico tarda unos 5 días
     hábiles).
   - En Desarrollador, vincúlalas a la key. Si hay que crear una key nueva, actualiza `PEY_API_KEY`, vuelve a
     registrar el webhook y pon el nuevo `whsec_` en `PEY_WEBHOOK_SECRET`; luego corre `--sync-env`.
