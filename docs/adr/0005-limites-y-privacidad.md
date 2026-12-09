# ADR 0005 — Límites y privacidad desde el núcleo

- Estado: aceptada · 2026-12-09 (lecciones de Telón ADR 0015 y 0019)

## Contexto

Una liga de bolsa se comparte por WhatsApp: cualquiera puede pedir cobros. Una cobranza muestra montos de clientes.

## Decisión

- **Cobros por IP** (`CUADRA_PAY_RATE_PER_MINUTE`, 60/min: en un restaurante muchos celulares comparten red) y
  **máximo 3 notificaciones al mismo celular en 10 min**; la llave del celular es un HMAC, el número no se guarda
  (solo `••••1234`).
- El limitador vive en `CuadraServiceProvider::boot()`: con rutas en caché el callback `then:` no corre (bug de
  producción encontrado en Telón).
- **Token del organizador** comparado en tiempo constante; 10 fallos por IP y minuto → 429.
- **Vista pública** (`GET /api/pools/{id}`): en una cobranza no aparece ninguna factura; cada cliente recibe la liga de
  la suya (`/api/pools/{id}/slots/{slotId}`, ids ULID no adivinables). En regalo y comidas solo aparecen cupos pagados.
- CORS solo para el propio origen (`APP_URL`).

## Consecuencias

- Las pruebas que repiten celulares deben usar números distintos o subir `CUADRA_PUSH_PER_PHONE`.
- La lista de quién debe en una cuenta (caso 16) sí es pública dentro de la liga: es el punto de la cuenta compartida.
