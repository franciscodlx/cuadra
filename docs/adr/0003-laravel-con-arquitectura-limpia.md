# ADR 0003 — Laravel 13 con arquitectura limpia

- Estado: aceptada · 2026-12-09 (misma base que Telón)

## Contexto

El usuario pidió Laravel «como en Telón», con clean code y arquitectura limpia, pruebas y documentación.

## Decisión

Capas con dependencias hacia adentro, verificadas por `tests/Unit/ArchTest.php` (Pest arch):

- `app/Domain` — PHP puro: `Pool`, `Slot`, `PaymentRequest`, `Money` (centavos), `Phone`, eventos.
- `app/Application` — casos de uso (`OpenPool`, `RequestPayment`, `HandlePaymentNotification`, `PaymentApplier`,
  `ReconcilePayments`, `ExpireHolds`, `ServeMeal`, `ClosePool`, `AddInvoice`, vistas) y **puertos** (interfaces).
- `app/Infrastructure` — adaptadores: base de datos (query builder, sin Eloquent), Pey real y simulador, bitácora y
  transmisión, reloj, ids.
- `app/Http` / `app/Console` — bordes: validación, traducción de errores a HTTP, demo de consola.
- `app/Providers/CuadraServiceProvider.php` — única raíz de composición.

Herramientas: Pest (unit, feature, arquitectura), PHPStan/Larastan nivel 8, Pint, husky + commitlint (Conventional
Commits en español) y lint-staged.

## Consecuencias

- El dominio se prueba sin base de datos ni red (milisegundos).
- Cambiar Pey por el simulador o por otro proveedor es cambiar un binding.
- Más archivos que un CRUD de Eloquent; a cambio, las reglas del dinero viven en un solo lugar.
