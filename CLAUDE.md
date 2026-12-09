# CLAUDE.md — Cuadra

Hackatón México 2026, reto «Coordinación y control para negocios» (casos 16–20): una bolsa con cupos que se confirman
al pagar con CoDi (API de Pey); Muse (Meta) como agente desde la iteración 3. Guía: `README.md`. Arquitectura:
`docs/ARCHITECTURE.md`. Decisiones: `docs/adr/`.

## Reglas del proyecto

- **Commits:** desde la iteración 3 el usuario pidió que Claude haga un commit por iteración, solo cuando `npm run check` y `npm run e2e` pasan, con un mensaje de una línea en Conventional Commits en español (p. ej. `feat(muse): …`) y **sin** líneas de coautoría. **Nunca `git push`.**
- **Secretos:** `.env` en la raíz (`PEY_API_KEY`, `PEY_WEBHOOK_SECRET`, `ADMIN_TOKEN`, `MODEL_API_KEY`). No lo leas ni imprimas valores; si necesitas comprobarlo, revisa solo que la variable exista o su longitud.
- **Dinero real:** `PEY_MODE=live` cobra de verdad (Pey no tiene sandbox). No ejecutes cobros live sin que el usuario lo pida. Para todo lo demás usa el simulador.
- **Capas (ADR 0003):** `app/Domain` (PHP puro) ← `app/Application` (casos de uso + puertos) ← `app/Infrastructure` | `app/Http` | `app/Console`. Nada de Eloquent ni facades en Domain/Application; `tests/Unit/ArchTest.php` lo hace cumplir.
- **Un motor (ADR 0001):** los cinco casos son tipos de `Pool`. Una regla nueva de un caso va en el agregado, no en el controlador.
- **Dinero en centavos** (`Money`) en el dominio; a pesos solo en los bordes (Pey, HTTP).
- **Idempotencia (ADR 0002):** cualquier efecto nuevo de un pago va en `PaymentApplier` → `Pool::applyPayment` (lo usan webhook y conciliación), dentro de la `UnitOfWork`; publicar solo vía `AfterCommit`.
- **Cupos escasos (ADR 0006):** nunca confirmar más lugares de los que hay; un pago sin lugar queda `overflow` («por devolver»).
- **Webhooks** en `routes/webhooks.php`, fuera del grupo `web` (sin CSRF/sesión).
- **Rutas en caché:** nada de lógica en el callback `then:` de `bootstrap/app.php` salvo registrar rutas; limitadores en `CuadraServiceProvider::boot()` (ADR 0005).
- Composición solo en `app/Providers/CuadraServiceProvider.php`.
- **Pantallas (ADR 0007):** `resources/js`. Lógica en `lib/` pura y con prueba (`grid.ts`, `events.ts`, `payment.ts`, `parse.ts`); las pantallas nunca suman dinero: piden la vista al servidor tras cada hecho. «¡Quedó!» solo con `slot.status = paid`. Cualquier pantalla nueva pasa axe en claro y oscuro (`e2e/accesibilidad.spec.ts`).
- **Agente (ADR 0008):** las herramientas de `Application/Agent/PoolTools` solo leen o calculan; crear/cerrar/cobrar NUNCA es una herramienta. Toda propuesta pasa por `PoolDraft` + `OpenPool::preview` y se confirma con `POST /api/pools`. Un cambio al prompt o a las herramientas se mide con `php artisan cuadra:evals` (guionado: 100 %; Muse a mano, cuesta). Las pruebas usan el guionado o `Http::fake`, nunca Muse real.
- **Conciliación (ADR 0010):** un pago confirmado que no casa nunca se descarta en silencio: va por `StrayPaymentRouter` (solo se aplica solo con referencia única que no exceda y sin metadata alterada) o queda en `stray_payments`. Asignar es SIEMPRE acción humana por `ResolveStrayPayment` → `PaymentApplier`. Muse (`PaymentMatcher`) solo ordena candidatos reales (alias en `enum`); un cambio al prompt o a las reglas se mide con `php artisan cuadra:evals-conciliacion` (reglas 100 %).
- **Sin CoDi (ADR 0012):** `CodiAvailability` (`CodiSwitch`, `PEY_CODI=auto|on|off`) se revisa en `RequestPayment` ANTES de apartar. Un canal CoDi nuevo se anota como servicio `codi` en `ObservedPaymentGateway`; nunca sondear a Pey creando QR de prueba. Las pantallas leen `boot.codi` y cambian a tarjeta con `CODI_NOT_ENABLED`.
- **Diagnóstico de Pey (ADR 0013):** `PeyDiagnosis` es pura; `PaymentAccountProbe` solo hace GET (nunca crear QR/ligas de prueba). Cada método se juzga por SUS cobros (`card`, `codi` en `ServiceHealth`), nunca por `pey` (lo pisa cualquier GET exitoso). Un rechazo de Pey nuevo que diga algo de la cuenta va en `PaymentProviderError::kind()` + `bootstrap/app.php` + `PeyDiagnosis`.
- **Despliegue (ADR 0009):** `Dockerfile` + `deploy/` (compose de 4 roles, `deploy.sh`, `smoke.sh`). Una variable nueva que en live sea obligatoria va también en `cuadra:preflight` (sin imprimir valores). Nada de `env()` fuera de `config/` (la imagen corre con `config:cache`). Nunca desplegar ni sincronizar `.env` al homelab sin que el usuario lo pida.
- **Pruebas y scheduler:** no uses `schedule:run` en pruebas (las tareas cada 5/30 s hacen que espere el resto del minuto); llama al caso de uso.

## Comandos

- `composer check` (Pint + PHPStan nivel 8 + Pest) · `npm run check` (+ tsc + Vitest) · `npm run e2e` (Playwright + axe; levanta `e2e/serve.sh` en :7289 con Reverb en :7288, falla si el puerto está ocupado).
- `php artisan cuadra:preflight` · `deploy/smoke.sh [url]` (solo lectura, sin dinero) · `docker build -t cuadra .`
- `php artisan cuadra:audit` (consistencia banco ↔ libro ↔ cupos) · `deploy/load/run.sh` (k6 sobre la imagen de producción, :7286; tarda ~2 min)
- `php artisan cuadra:evals-conciliacion [--model=muse]` (pagos sin dueño)
- `php artisan cuadra:evals [--model=muse]` (evals del agente) · `composer demo` (los cinco casos con el simulador) · `composer dev` (app :7280 + cola + scheduler + Reverb :7282 + Vite :7281).
- Pruebas puntuales: `php artisan test --compact --filter=...`.
