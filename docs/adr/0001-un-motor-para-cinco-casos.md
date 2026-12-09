# ADR 0001 — Un motor para los cinco casos: la bolsa con cupos

- Estado: aceptada · 2026-12-09

## Contexto

El reto «Coordinación y control para negocios» propone cinco casos: 16 cuenta entre varias personas, 17 regalo
colectivo, 18 taller con lugares pagados, 19 facturas que se concilian solas y 20 comidas patrocinadas. La guía
pide empezar con «una pantalla, un cobro y una acción que se pueda comprobar», confirmar en el servidor y no cumplir
dos veces el mismo cargo.

Los cinco comparten la misma forma: **algo que se reparte en partes, y cada parte solo es de alguien cuando su pago
se confirma**.

## Decisión

Un solo agregado, `Pool` (la **bolsa**), con `Slot` (los **cupos**). Cada caso es un tipo de bolsa (`PoolKind`) con
su constructor y sus reglas:

| Caso | Bolsa | Un cupo es… | Se completa cuando… | Acción comprobable |
|---|---|---|---|---|
| 16 | `split` | la parte de una persona (iguales o con montos fijos) | todas las partes están pagadas | «Ana ya pagó» |
| 17 | `gift` | una aportación libre (mínimo $1, con mensaje) | lo pagado llega a la meta | la barra llega a la meta |
| 18 | `workshop` | uno o más lugares apartados mientras se paga | todos los lugares están pagados | el lugar se confirma o se libera |
| 19 | `invoices` | una factura con referencia de 7 dígitos | todas las facturas están pagadas | la factura se marca sola (abonos incluidos) |
| 20 | `meals` | un patrocinio de N comidas | nunca (siempre se puede patrocinar) | el mostrador sirve una comida pagada |

Reglas comunes en el agregado: el dinero solo entra por `applyPayment` (con dinero ya confirmado), los pagos parciales
se acumulan, lo que se paga de más se señala (`Overpaid`) y cada cambio deja un hecho (`PoolEvent`) que la
aplicación publica después del commit.

## Consecuencias

- Un solo camino de pago (webhook, conciliación, idempotencia) sirve a los cinco casos: se prueba una vez.
- Los hechos son un catálogo cerrado (`PoolEventType`) en una sola clase: las pantallas reciben siempre la misma forma.
- El agregado carga todos sus cupos (máx. 200): suficiente para mesas, salones, talleres y cobranzas pequeñas;
  más grande requeriría paginar cupos fuera del agregado.
