# Guion de la demo en vivo (3 minutos)

> Reto «Coordinación y control para negocios» · casos 16–20 con **un solo motor**: la bolsa con cupos que se confirman
> al pagar con CoDi (Pey).

## Antes (T-60 min)

- [ ] `deploy/smoke.sh` en verde: salud, pantallas, **webhook alcanzable (401 con firma inválida, no 403 del WAF)**,
      ruta de cobro viva, agente protegido, WebSocket por el túnel, CSP.
- [ ] **Prueba las notificaciones del banco hoy**: ensayo de $1 (`docs/DESPLIEGUE.md` §6). En portal.pey.mx → Webhook
      Logs debe verse `200`; en el organizador, **Avisos del banco** → «aplicado».
- [ ] `php artisan cuadra:audit` en el servidor (`docker compose … exec web php artisan cuadra:audit`): todo ✓.
- [ ] Bolsas de la demo abiertas (desde el organizador, con el token):
  - **Cena de Lalo** — cuenta entre varios: $40 entre Ana, Beto y tú ($13.34, $13.33, $13.33), o $3 si la sala es de jueces.
  - **Taller de cerámica** — 2 lugares a $1, apartado de 2 minutos.
  - **Cobranza de diciembre** — importada del CSV de ejemplo (3 facturas pequeñas).
- [ ] Laptop del proyector con `/mesa/{id}` de la cena a pantalla completa; laptop propia con `/organizar`.
- [ ] Celular propio con la app del banco. Hotspot listo como internet de respaldo.
- [ ] Foto de un ticket real en el celular o la laptop (para Muse).

## El guion

| Tiempo | Qué pasa en pantalla | Qué dices |
| --- | --- | --- |
| 0:00 | `/organizar` → «Pídeselo a Muse»: subes la **foto del ticket** de la cena | «Coordinar dinero entre varias personas siempre termina en un grupo de WhatsApp y alguien que nunca pagó. Cuadra lo resuelve con cupos que solo se llenan cuando el banco confirma el pago.» |
| 0:20 | Muse lee el TOTAL y propone el reparto en **borrador punteado** («todavía no existe ni cobra») → **Abrir esta bolsa** | «Muse, el modelo de Meta, lee el ticket y propone; nada se crea ni se cobra hasta que yo confirmo.» |
| 0:40 | Proyector: la **pantalla de mesa** con el QR y la cuadrícula vacía. Escaneas y pagas tu parte | «Cada quien escanea y paga su parte con CoDi, sin app nueva ni registro.» |
| 1:00 | Tu cuadro se llena en tinta, «¡Quedó!» en el celular, aviso en la mesa | «Ese cuadro se llenó porque nuestro servidor le preguntó a Pey si el pago existe. Si el banco avisa dos veces, cuenta una.» |
| 1:15 | Taller: apartas el último lugar, **otra persona** intenta y ve «sin lugares». Si alguien paga tarde → «Por devolver» | «Los lugares escasos no se venden de más: un pago tardío queda por devolver, nunca un lugar extra.» |
| 1:40 | Organizador → **Pagos por revisar**: llega un pago «pago fact F102 cafe raiz» con un QR viejo. Sugerencia **Muy probable: F-102**, con sus razones | «La vida real: alguien paga con el QR impreso en una factura vieja. El dinero no se pierde: Cuadra sugiere de quién es y por qué; yo decido.» |
| 2:00 | **Asignar a F-102** → la factura queda pagada. Un pago con la referencia correcta **se concilia solo** | «Si la referencia identifica la factura sin duda, se concilia sola. Si hay duda, decide una persona. Muse solo puede elegir entre facturas reales.» |
| 2:20 | **Reporte de cierre**: «✓ Cuadra: $X en N cargos de Pey = $X aplicados a los cupos». Descargar CSV | «Al cierre, Cuadra comprueba lo que dijo el banco contra lo que tienen los cupos. Si no cuadra, lo dice.» |
| 2:40 | Diapositiva o terminal con los números de carga y `cuadra:audit` | «Con 2,672 pagos en un minuto y 2,461 avisos repetidos: cero cobros dobles, cero lugares de más, cero pagos perdidos. Auditado.» |

## Plan B

| Si pasa esto | Haz esto | Lo que ve la sala |
| --- | --- | --- |
| CoDi aún no activo en Pey | Con `PEY_CODI=off` (o `auto`, que lo detecta al primer rechazo) la página ofrece solo **tarjeta** y el pago se confirma igual (ADR 0012). Sin red ni Pey: copia local en simulador (`composer dev`) con «Simular pago del banco (demo)» | Solo «Tarjeta» en el celular; la cuadrícula se llena igual |
| Muse tarda o no responde | Nada: contesta el asistente guionado (la pantalla lo avisa) o llena el formulario; sin red: `AGENT_MODEL=scripted` | Un borrador igual, sin leer la foto |
| Se cae el internet del lugar | Hotspot del celular | La pantalla se reconecta y se pone al día con la bitácora |
| El WebSocket está bloqueado | Nada: las pantallas sondean cada 2 s («Actualizando cada 2 s») | Igual, con 1–2 s de retraso |
| Un pago no aparece | **Conciliar ahora** (también corre sola cada 30 s) | El cuadro se llena en segundos |
| El aviso llega sin cobro (QR viejo) | Está en **Pagos por revisar**; asigna con la sugerencia | La factura se paga |
| Alguien pagó de más o tarde | **Por devolver** → devuélvelo desde tu banca y **Ya le devolví** | El cierre queda sin pendientes |

## Números para el jurado

- **213** pruebas Pest (dominio de los 5 casos, firma Standard Webhooks con el vector oficial, idempotencia,
  conciliación, arquitectura), **24** Vitest y **58** Playwright con axe (WCAG 2.2 AA) en claro/oscuro y
  escritorio/celular.
- Muse real: agente **14/14** en sus evals (foto del ticket incluida) y conciliación **12/12** (apodos, folios con
  errata, un concepto que intenta darle órdenes).
- Carga (`deploy/load/run.sh`, imagen de producción, 60 s): **30,275 peticiones (~487/s)**, **2,672 pagos** del banco
  con **2,461 avisos repetidos bloqueados**, 1,200 intentos por 30 lugares del taller, **0 errores**, p95 de lectura
  152 ms; `cuadra:audit`: ningún cargo perdido ni contado dos veces, ningún taller sobrevendido, cada bolsa cuadra.
- Tres capas de idempotencia (bandeja `webhook-id`, libro por `transactionId`, cupo que se paga una vez),
  confirmación con Pey antes de cumplir, conciliación cada 30 s, y ningún peso sin dueño fuera de una pantalla.
