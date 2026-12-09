# ADR 0012 — Cobrar con tarjeta mientras la cuenta de Pey no tiene CoDi

- Estado: aceptada · 2026-12-09

## Contexto

Cuadra quedó en producción en modo live, pero Pey todavía no activa CoDi en la cuenta. Pey responde 403 «API key does
not have CoDi enabled» a cada QR o aviso al celular, y Cuadra lo traducía a un 424 que la página mostraba como error.
Quien pagaba tenía que adivinar que debía elegir «Tarjeta» y volver a intentarlo. En el taller, cada intento fallido
además apartaba un lugar durante un momento, aunque se soltaba al instante.

La liga de pago con tarjeta ya funcionaba de punta a punta: el webhook `payment_link.status_updated`, la confirmación
con `GET /transaction` y la conciliación de la liga.

## Decisión

- **`PEY_CODI`** (`auto` por defecto · `on` · `off`) y el puerto `CodiAvailability`, implementado por `CodiSwitch`.
  - `off`: no se ofrece CoDi. Es la opción para fijar mientras Pey no lo active.
  - `auto`: se ofrece CoDi hasta que un cobro CoDi falla con `codi_not_enabled`. Desde ahí se cobra solo con tarjeta
    durante `PEY_CODI_RECHECK_SECONDS` (600). Pasado ese tiempo, el siguiente cobro vuelve a probar CoDi, así que en
    cuanto Pey lo activa se nota sin redesplegar. Un éxito de la liga no dice nada de CoDi.
  - No se sondea a Pey: un QR de prueba sería un objeto real en la cuenta.
- `ObservedPaymentGateway` anota los cobros CoDi como el servicio `codi` (aparte de `pey`), y `CodiSwitch` lee de ahí.
- **`RequestPayment`** revisa la disponibilidad **antes** de apartar: si no hay CoDi, responde `CODI_NOT_ENABLED` sin
  tocar el cupo ni llamar a Pey.
- **Pantallas**: el arranque de la página trae `codi`.
  - Sin CoDi, el celular ofrece solo «Tarjeta», ya marcada, y lo dice en una línea.
  - Si la página se abrió antes de saberlo y el servidor responde `CODI_NOT_ENABLED`, cambia a tarjeta sin borrar lo
    escrito y avisa que no se cobró nada.
  - El organizador ve un aviso. La pantalla de mesa no cambia: su QR abre la página de la bolsa, no es un cobro CoDi.
- `/healthz` dice `codi: on | off | auto-on | auto-off`, y `/api/operator/health` agrega el último resultado de CoDi.

## Consecuencias

- Hoy se puede cobrar dinero real con tarjeta. Cuando Pey active CoDi, basta con `PEY_CODI=auto` (o `on`) y
  `deploy/deploy.sh --sync-env`, o esperar a que `auto` lo note solo.
- En `auto`, cada 10 minutos una persona puede recibir un rechazo de CoDi que la página convierte en tarjeta. Con
  `off` eso no pasa.
- La tarjeta tiene comisión de Pey distinta a la de CoDi. El libro y el reporte de cierre usan el monto base de la
  transacción (ADR 0002), así que cuadran igual.
