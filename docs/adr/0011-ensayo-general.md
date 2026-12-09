# ADR 0011 — Ensayo general: carga sobre la imagen de producción y auditoría independiente

- Estado: aceptada · 2026-12-09

## Contexto

Las pruebas unitarias, de feature y E2E demuestran las reglas una petición a la vez. La demo y un negocio real
traen concurrencia: muchas personas pagando al mismo tiempo, el banco reintentando avisos, varios workers aplicando
pagos en paralelo sobre SQLite y gente peleando por el último lugar del taller.

## Decisión

- **`cuadra:audit`** lee la base **directamente**, sin el dominio (un error del dominio no debe auditarse a sí mismo), y
  falla si: alguna bolsa no cuadra (Σ libro de cargos ≠ Σ pagado en sus cupos); un cargo apunta a un cupo de otra
  bolsa; un taller tiene más lugares pagados que su capacidad; el estado de un cupo no coincide con su dinero; un pago
  sin dueño asignado no está en el libro (o uno sin asignar sí); o algún pago del simulador no está ni en el libro ni en
  «Pagos por revisar». Solo imprime conteos.
- **`deploy/load/run.sh`** levanta el **mismo compose de producción** (4 workers, simulador, puerto 7286) y corre k6
  con modelo abierto: abonos a 200 facturas con 2 entregas por aviso, un taller de 30 lugares con apartados en
  paralelo y 3 entregas por cargo (`422 sin lugares` es la respuesta esperada), pagos sin cobro (la mitad con la
  referencia correcta) y pantallas sondeando. Al final espera la cola y corre la auditoría.
- **`docs/DEMO.md`**: lista previa (smoke, ensayo de $1 con Webhook Logs de Pey, auditoría), guion de 3 minutos,
  plan B y números.

## Resultados (2026-12-09, Mac local)

| Carga | Peticiones | Pagos del banco | Avisos repetidos | Errores | p95 lectura / cobro / pago | Auditoría |
| --- | --- | --- | --- | --- | --- | --- |
| 30 s · 10 abonos/s · 5 apartados/s · 150 pantallas | 5,316 | 362 | 361 | 0 | 122 / 29 / 22 ms | ✓ |
| 60 s · 40 abonos/s · 20 apartados/s · 4 sin cobro/s · 400 pantallas | 30,275 | 2,672 | 2,461 | 0 | 152 / 141 / 60 ms | ✓ |

En la segunda, 1,200 intentos por 30 lugares: 30 pagados, ninguno de más. Un aviso salió `duplicate` en la bandeja:
la conciliación (cada 30 s) encontró ese pago antes de que llegara su aviso; el libro por `transactionId` lo contó una
vez, como se diseñó (ADR 0002).

## Consecuencias

- Hay un número para el jurado que no depende de la red del lugar.
- Lo único que no se puede ensayar en local es el banco real: el cargo de $1 y los Webhook Logs de Pey quedan en la
  lista previa de la demo, a cargo de quien organiza.
