# ADR 0007 — Pantallas: una cuadrícula, tiempo real con bitácora y el servidor como única verdad

- Estado: aceptada · 2026-12-09

## Contexto

Los cinco casos necesitan cuatro pantallas distintas (organizador, celular, mesa/salón, mostrador) que muestren lo
mismo: qué cupos ya están confirmados. El reto pide «una pantalla, un cobro y una acción que se pueda comprobar», y las
pantallas no deben poder mentir: un «¡pagado!» antes de que el servidor confirme sería cumplir antes de cobrar.

## Decisión

1. **React + TS dentro de Laravel** (Vite + `laravel-vite-plugin`), una sola página (`resources/views/cuadra.blade.php`)
   con un bloque JSON de arranque (`PageController`): pantalla, bolsa, cupo, simulador y a dónde conectarse.
2. **La cuadrícula** (`resources/js/lib/grid.ts`, pura y probada) traduce cualquier bolsa a cuadros: una parte, un
   lugar, una factura, una comida o un tramo (1/20) de la meta del regalo. Estados con color **y** patrón (pagado
   lleno, apartado rayado, abonado a la mitad, servido tachado); el lector de pantalla recibe el resumen en palabras.
3. **Tiempo real = bitácora + aviso**: cada hecho ya se guarda con secuencia en `pool_events` (iteración 1). Reverb lo
   transmite por el canal público `bolsa.{id}`; si el WebSocket no abre en 3 s la pantalla sondea `/events?after=N`
   cada 2 s, y aun con WebSocket se pone al día cada 15 s. Los repetidos se descartan por secuencia y, tras cada hecho,
   **se vuelve a pedir la vista**: el navegador nunca suma por su cuenta.
4. **«¡Quedó!» solo con el cupo pagado** (`GET /api/payments/{id}` cada 1.5 s → `slot.status`). El celular recuerda el
   cobro en `sessionStorage` (y en `?pago=` al volver de la liga de tarjeta) para sobrevivir a una recarga.
5. **El QR de la mesa no es un cobro**: lleva a la página de la bolsa; cada quien paga su propio cupo en su celular.
6. **Accesibilidad WCAG 2.2 AA verificada con axe** en claro y oscuro, escritorio y celular; foco al encabezado al
   cambiar de paso, errores anunciados (`form-a11y`), avisos en `aria-live`, controles ≥ 44 px, fuentes propias
   (Atkinson Hyperlegible Next para leer, Bricolage Grotesque para cifras) servidas por Vite: la CSP no abre otro origen.
7. **CSP** en las pantallas: solo scripts propios y el WebSocket de Reverb; `frame-ancestors 'none'`.

## Consecuencias

- Sin Reverb todo sigue funcionando (sondeo); en el homelab Reverb va detrás del mismo túnel.
- El organizador usa la vista completa (`/admin`) con el mismo hook (`usePoolLive({ load })`).
- Los avisos del banco del panel se filtran por bolsa (`GET /api/operator/webhooks?pool=`).
