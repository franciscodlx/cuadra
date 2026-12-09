# ADR 0002 — Confirmación en el servidor e idempotencia en tres capas

- Estado: aceptada · 2026-12-09 (portada de Telón ADR 0002, que viene de Arranca)

## Contexto

Pey reintenta webhooks; un QR de CoDi puede pagarse más de una vez; el banco puede tardar o un aviso perderse. Un cupo
confirmado dos veces sería un lugar vendido de más o una factura cobrada doble.

## Decisión

1. **Firma**: Standard Webhooks sobre el cuerpo crudo, ventana de 5 min, varias firmas (rotación). Cuerpos > 64 KB → 413.
2. **Confirmación**: antes de cumplir, `GET /transaction/{id}` en Pey (`PEY_CONFIRM_WITH_PROVIDER=true`). Vale el
   **monto base** que reporta Pey, no el del aviso. Si aún no está `PAID` → `503` (Pey reintenta) sin registrar la entrega.
3. **Idempotencia**: bandeja por `webhook-id` (las reentregas solo suman `repeats`), libro de cargos con PK
   `transactionId` (`INSERT OR IGNORE`: decide la base, no una lectura previa). Todo en una transacción `BEGIN IMMEDIATE`.
4. **Casar el pago**: por `metadata.externalMetadata.paymentRequestId`, luego `codiQrId`, luego `transactionId`. Si la
   metadata dice otro cupo (`slotId`), no se aplica (`unmatched`).
5. **Conciliación**: cada 30 s (y con «Conciliar ahora») se pregunta a Pey por los cobros recientes y se aplica lo pagado
   por el **mismo** `PaymentApplier`. Gane quien gane (aviso o conciliación), el cargo se cumple una vez.
6. **Efectos después del commit**: la bitácora y la transmisión a pantallas ocurren solo si la transacción confirmó.

## Consecuencias

- El endpoint responde 2xx también a duplicados e ignorados: Pey deja de reintentar.
- Crear cobros (`POST /codi/*`, `/payment-link/create`) nunca se reintenta solo: Pey no ofrece llave de idempotencia.
- El QR vigente de un cupo se reutiliza mientras lo que falta no cambie; tras un abono se emite uno por el resto.
