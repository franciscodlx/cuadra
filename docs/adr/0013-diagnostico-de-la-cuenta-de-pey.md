# ADR 0013 — Diagnóstico de la cuenta de Pey

- Estado: aceptada · 2026-12-09

## Contexto

En producción, un pago con tarjeta falló con `API key has no payment methods enabled`. La documentación de Pey
(docs.pey.mx, «Crear una API key») explica que una key solo cobra si está vinculada a una **cuenta de pago**:
- «stripe» para tarjeta, Apple Pay y Google Pay;
- «codi» para una cuenta bancaria mexicana, que Banxico registra en unos 5 días hábiles.

Las cuentas de pago se crean en portal.pey.mx → Finanzas y se vinculan a la key en Desarrollador. Pey no tiene un
endpoint que diga qué métodos tiene una key, y crear un cobro de prueba es crear un objeto real.

Antes, la falla solo quedaba en el registro técnico. Quien organiza no sabía qué hacer, y quien pagaba veía «El banco
rechazó el cobro».

## Decisión

- **Cada método se juzga por sus cobros.** `ObservedPaymentGateway` anota aparte los cobros con liga (`card`) y los
  CoDi (`codi`). Solo cuenta lo que dice algo de la cuenta: `payments_not_enabled` y `codi_not_enabled`. Una consulta
  aceptada (`GET /transaction`) o un Pey caído no cambian lo que se sabe de un método.
- **`payments_not_enabled`** reconoce tanto «has no payment methods enabled» como «Missing bankAccountId or
  stripeAccountId». La persona que paga ve «Esta bolsa todavía no puede recibir pagos… No se cobró nada.»
- **`PeyDiagnosis`** (pura, en Application) traduce lo que se sabe a un estado con pasos:
  `ok` · `simulator` · `key_rejected` · `no_payment_accounts` · `codi_pending` · `codi_error` · `unreachable` ·
  `untested`.
- **`PaymentAccountProbe`** hace solo dos consultas de lectura:
  - `GET /transaction/{inexistente}`: un 404 significa que Pey acepta la key; un 401/403, que la rechaza.
  - `GET /bank-account/{PEY_BANK_ACCOUNT_ID}` (opcional): el `codiStatus` ante Banxico.
- **Dónde se ve:**
  - `cuadra:pey-doctor` en consola. Sale con 1 si no se puede cobrar.
  - `diagnosis` en `/api/operator/health`.
  - En el organizador, el panel «Tu cuenta de Pey», solo si hay algo que hacer, con «Revisar otra vez».

## Consecuencias

- Un rechazo de Pey se convierte en pasos concretos en el portal, sin cobrar nada.
- El diagnóstico «no hay cuenta de pago» se quita solo con el primer cobro que Pey acepte.
- Si Pey publica un endpoint de métodos de la key, va en `PaymentAccountProbe` sin tocar el resto.
