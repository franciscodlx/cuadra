# ADR 0010 — Conciliación inteligente: el dinero sin dueño nunca se pierde de vista

- Estado: aceptada · 2026-12-09

## Contexto

Hasta la iteración 4, un aviso de pago confirmado que no casaba con ningún cobro de Cuadra quedaba solo como
`unmatched` en la bandeja de avisos: el dinero estaba en la cuenta, pero ninguna pantalla lo mostraba. En la vida
real pasa seguido en una cobranza: el cliente paga con el QR que venía impreso en una factura vieja, escribe la
referencia a mano o la metadata no coincide. Además faltaba lo que pide un cierre: cargar las facturas desde el
sistema de facturación, registrar las devoluciones y comprobar que las cuentas cuadran.

## Decisión

1. **Pago sin dueño (`StrayPayment`, dominio).** Si un pago confirmado no casa con un cobro, `StrayPaymentRouter`
   lo registra una vez (llave = `transactionId`, como el libro de cargos) con su monto, referencia, concepto, clave de
   rastreo y **por qué** no casó. Resultado en la bandeja: `stray`. Se resuelve una sola vez: **asignado** a un cupo o
   **descartado** con una nota obligatoria («era de otro negocio; lo devolví»).
2. **Se concilia sola solo con certeza.** Si la referencia de 7 dígitos identifica a **un** cupo abierto, el pago no
   excede lo que falta y **no** trae metadata de Cuadra alterada, se aplica sin preguntar (`source = referencia`).
   Cualquier duda → la decide una persona.
3. **Sugerencias en dos capas, ninguna aplica.**
   - `RuleMatcher` (Application, determinista, sin costo): referencia, folio en el concepto (también «F102» o «F 102»,
     sin confundir F-102 con F-1020), número del folio, nombre del cliente o de la persona (sin acentos ni palabras
     vacías) y monto. Cada punto trae su razón en palabras; confianza alta/media/baja.
   - `PaymentMatcher` (puerto) → `MusePaymentMatcher`: Muse ve una lista corta (≤ 12) de cupos reales con alias
     `c1…c12` y una salida `json_schema` cuyo `enum` son esos alias: no puede inventar un cupo. El concepto va entre
     `<concepto>` y el prompt dice que es un dato, nunca una instrucción. Si Muse falla, quedan las reglas.
   - Asignar es un botón de quien organiza (con confirmación) que pasa por el mismo `PaymentApplier` (libro por
     `transactionId`, `source = a mano`). Una bolsa cerrada o un cupo ya pagado se niegan.
4. **Facturas por CSV.** `InvoiceCsv` (Application, puro) lee `,` `;` o tabulador, encabezados en español en cualquier
   orden (o sin encabezado), montos «$1,250.50» o «1.250,50», BOM y Windows-1252 (el navegador decodifica con
   `TextDecoder` antes de enviar). `POST /api/invoices/parse` solo devuelve vista previa con errores por renglón;
   `POST /api/pools/{id}/invoices/import` agrega todo en una transacción y salta folios repetidos (importar dos veces
   no duplica).
5. **Devoluciones resueltas.** `Pool::settleRefund` registra que quien organiza devolvió desde su banca (pago sin
   lugar o lo pagado de más). Cuadra **no mueve** ese dinero; evento `RefundSettled`.
6. **Reporte de cierre.** `GetClosingReport`: cada cupo con sus cargos y de dónde vinieron (su cobro, por referencia,
   a mano), lo que falta y lo que hay que devolver, y una comprobación independiente de la pantalla:
   **Σ libro de cargos = Σ pagado en los cupos**. Si no cuadra, lo dice. Se descarga como CSV para Excel (UTF-8 con
   BOM, sin fórmulas inyectables).
7. **Evals deterministas** (`evals/matcher.json`, `cuadra:evals-conciliacion`): 10 casos que las reglas deben pasar
   (gate en Pest) y 2 que solo resuelve un modelo (apodo del cliente, folio con erratas). Muse real 2026-12-09:
   **12/12**, 3.4–13.7 s por pago.

## Consecuencias

- Ningún peso confirmado queda fuera de una pantalla: o está en un cupo, o en «Pagos por revisar», o descartado con
  una nota de quién y por qué.
- La automatización es conservadora a propósito: solo la referencia exacta concilia sola. El costo es que algunos pagos
  claros esperan un clic; la alternativa (aplicar por concepto o por Muse) movería dinero con una suposición.
- `charges.payment_request_id` ahora admite nulo (pagos asignados) y `charges.source` dice de dónde vino cada cargo.
- El simulador agrega `issueForeignQr` / `POST /api/simulator/deposits` para ensayar pagos sin dueño.
