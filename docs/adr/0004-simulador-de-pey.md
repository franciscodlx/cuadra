# ADR 0004 — Simulador de Pey en el mismo puerto

- Estado: aceptada · 2026-12-09 (portada de Telón ADR 0004)

## Contexto

Pey no tiene sandbox: `PEY_MODE=live` cobra dinero real. La guía pide «probar las notificaciones del banco antes de la
demo».

## Decisión

`PeySimulator` implementa el mismo puerto `PaymentGateway` que `PeyHttpGateway`. Al «pagar», guarda la transacción en
tablas `sim_*`, **firma el aviso con Standard Webhooks** y lo entrega al endpoint real `/webhooks/pey` (por HTTP en la
app, por el kernel en las pruebas y la demo de consola). Puede entregar 0 veces (aviso perdido → conciliación) o
varias (duplicados), y pagar otro monto (abonos).

- `POST /api/simulator/payments` existe solo en modo simulador (en live responde 404).
- El secreto de desarrollo es fijo y público; en live `PEY_WEBHOOK_SECRET` es obligatorio.

## Consecuencias

- Pruebas, demo y ensayo recorren exactamente el camino de producción (firma, bandeja, libro, conciliación).
- Lo único que no prueba el simulador es la red y el formato real de Pey: para eso, el contrato con `Http::fake`
  (`tests/Feature/PeyHttpGatewayTest.php`) y, antes de la demo, un cargo real de $1.
