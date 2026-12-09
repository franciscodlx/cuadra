# ADR 0006 — Lugares del taller: apartado con vencimiento y pago tardío «por devolver»

- Estado: aceptada · 2026-12-09

## Contexto

«Cupos que se confirman al pagar»: si el lugar se diera al pedir el cobro, quien no paga bloquea el taller; si se diera
solo al pagar, dos personas podrían pagar el último lugar. CoDi tarda segundos o minutos y el aviso puede llegar tarde.

## Decisión

1. **Apartar** (`Pool::reserve`) crea un cupo `held` por `holdSeconds` (10 min por defecto). La regla de cupo cuenta
   pagados + abonados + apartados vigentes y corre dentro de la transacción: nunca se aparta de más.
2. **El cobro vence con el apartado** (el TTL del QR/notificación es el menor de los dos).
3. **Si Pey falla al emitir**, el apartado se suelta en ese momento (`Pool::release`).
4. **Cada 5 s** `ExpireHolds` libera los apartados vencidos (`HoldExpired`).
5. **Pago tardío**: si el apartado venció, el pago vuelve a pedir lugar. Si hay, se confirma; si no, el cupo queda
   `overflow` («por devolver», evento `RefundNeeded`) y **no cuenta** como dinero de la bolsa. Nunca hay un lugar de más.
6. Un **abono parcial** conserva el lugar aunque el apartado venza.

## Consecuencias

- La devolución es manual en esta iteración (Pey no expone reembolsos de CoDi en la API usada); el panel la señala.
- El mismo mecanismo sirve para cualquier cupo escaso futuro (mesas, turnos, boletos).
