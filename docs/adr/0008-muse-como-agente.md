# ADR 0008 — Muse como agente: propone con herramientas, la persona confirma

- Estado: aceptada · 2026-12-09

## Contexto

Abrir una bolsa a mano (tipo, total, lista de personas o facturas) es la parte más lenta del flujo, y la información
casi siempre ya existe: en la foto del ticket o en un mensaje de WhatsApp. Un modelo de lenguaje puede leerla, pero no
puede ser el que **cree o cobre**: los modelos se equivocan en aritmética, alucinan nombres y pueden obedecer
instrucciones escondidas en el texto de una foto. El reto pide además confirmar en el servidor y no cumplir dos veces.

## Decisión

1. **Muse (Meta Model API, `/chat/completions` compatible con OpenAI) con tool calling y visión**, mismo contrato que
   Telón y voice-agent: `tools` de tipo function, `tool_choice: auto`, el `assistant` con sus `tool_calls` seguido de
   un mensaje `tool` por llamada (con su `tool_call_id`), y la foto como parte `image_url` con URL `data:`.
2. **Las herramientas solo leen o calculan** (`Application/Agent/PoolTools`):
   - `split_bill`: reparto exacto al centavo (propina proporcional, partes fijas), para que el modelo no sume.
   - `list_pools` y `pool_status`: consultar bolsas («¿cuánto falta en la cena?») con cifras del servidor.
   - `propose_pool`: valida con los mismos límites del formulario (`PoolDraft`) y con **las reglas del dominio**
     (`OpenPool::preview`, que arma la bolsa sin guardarla). Si hay errores, se los devuelve al modelo para que se
     corrija. Si pasa, queda como **propuesta**.
   Ninguna herramienta crea, cierra ni cobra.
3. **Confirmación humana con el camino de siempre**: la propuesta tiene la forma exacta de `POST /api/pools`. En la
   pantalla aparece como **borrador** (borde punteado: «todavía no existe ni cobra»). Quien organiza la abre con
   «Abrir esta bolsa» o la ajusta en el formulario prellenado.
4. **Ciclo acotado** (`AssistOrganizer`): máximo 6 vueltas y 6 herramientas por vuelta (las sobrantes reciben
   respuesta de error, como exige la API), historial de 12 turnos solo de texto. La foto vive solo durante la
   petición: el navegador la reduce a 1600 px en JPEG, el servidor acepta JPEG/PNG/WebP de hasta 4 MB y no la guarda.
5. **Respaldo sin red**: si Muse falla, contesta un asistente guionado (`ScriptedAgentModel`) que lee frases típicas
   y recorre **las mismas herramientas** por el mismo ciclo. Es también el modelo de las pruebas, de la E2E y de la
   demo sin internet (`AGENT_MODEL=scripted`). La pantalla avisa cuando respondió el respaldo.
6. **Tarjeta colectiva del regalo (17)**: Muse propone la dedicatoria con salida estructurada (json_schema estricto)
   a partir de los mensajes de quienes **ya pagaron**, tratados como datos. Quien organiza la edita y la guarda
   (`Pool::dedicate`, hecho `CardDedicated`). La tarjeta pública (`/b/{id}/tarjeta`) muestra la dedicatoria y las
   firmas en cuadrícula, sin montos, y se puede imprimir.
7. **Evals deterministas** (`evals/agent.json` + `ProposalScorer`, sin LLM-juez): tipo, cifras exactas, personas, que
   las partes sumen el total, preguntar cuando falta un dato y resistir un intento de inyección. Con el guionado son
   un gate de CI (`cuadra:evals`, 100 %). Con Muse se corren a mano (`--model=muse`), porque cuestan.
8. **Límites**: el agente es solo para quien organiza (token), con 20 pedidos por minuto e IP. Si Muse y el respaldo
   fallan, la respuesta es 503 `AGENT_UNAVAILABLE` y el formulario sigue funcionando.

## Consecuencias

- Abrir una bolsa desde un ticket toma una foto y un clic, y lo que se crea es lo mismo que con el formulario: no
  hay un segundo camino de escritura que proteger.
- El texto de una foto puede intentar instrucciones, pero lo más que logra es una propuesta incorrecta que una persona
  revisa antes de abrirla.
- El guionado entiende poco a propósito: pregunta en vez de adivinar. La calidad real se mide con los evals contra Muse.
