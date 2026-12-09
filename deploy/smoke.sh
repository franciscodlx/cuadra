#!/usr/bin/env bash
# Smoke de producción SIN mover dinero: salud, pantallas, webhook alcanzable a través de Cloudflare
# (firma inválida → 401 de la app, no 403 del WAF), rutas de cobro y del agente vivas, WebSocket por el
# túnel y encabezados.
#   deploy/smoke.sh [https://cuadra.franciscodlx.dev]
set -uo pipefail
BASE="${1:-https://cuadra.franciscodlx.dev}"
fail=0
ok() { echo "  ✓ $1"; }
ko() { echo "  ✗ $1"; fail=1; }
code() { curl -s -o /dev/null -w '%{http_code}' --max-time 10 "$@"; }

health=$(curl -s --max-time 10 "$BASE/healthz")
echo "$health" | grep -q '"ok":true' && echo "$health" | grep -q '"db":true' && ok "salud: $health" || ko "salud: ${health:-sin respuesta}"

page=$(curl -s --max-time 10 "$BASE/organizar")
echo "$page" | grep -q 'id="cuadra-boot"' && ok "las pantallas responden" || ko "las pantallas no responden"

asset=$(echo "$page" | grep -o '/build/assets/[^"]*\.js' | head -1)
[ -n "$asset" ] && [ "$(code "$BASE$asset")" = 200 ] && ok "assets compilados ($asset)" || ko "no se sirven los assets compilados"

hook=$(code -X POST "$BASE/webhooks/pey" \
  -H 'Content-Type: application/json' -H 'webhook-id: msg_smoke' -H "webhook-timestamp: $(date +%s)" \
  -H 'webhook-signature: v1,ZmlybWEtaW52YWxpZGE=' --data '{"type":"smoke"}')
[ "$hook" = 401 ] && ok "webhook alcanzable (firma inválida rechazada con 401)" ||
  ko "webhook respondió $hook (403 = WAF/Bot Fight de Cloudflare; agrega una regla Skip para /webhooks/pey)"

# Ruta de cobro viva (limitador incluido) sin crear cobros: una bolsa inexistente da 404, nunca 500.
pay=$(code -X POST "$BASE/api/pools/smokenoexiste/payments" \
  -H 'Content-Type: application/json' -H 'Accept: application/json' --data '{"channel":"qr"}')
[ "$pay" = 404 ] || [ "$pay" = 422 ] && ok "ruta de cobro viva ($pay en bolsa inexistente, sin tocar a Pey)" || ko "ruta de cobro respondió $pay"

# El agente exige el token de quien organiza: sin él, 401 (nunca 500 ni llamada a Muse).
agent=$(code -X POST "$BASE/api/agent/assist" -H 'Content-Type: application/json' -H 'Accept: application/json' --data '{"text":"hola"}')
[ "$agent" = 401 ] && ok "agente protegido (401 sin token)" || ko "agente respondió $agent sin token"

key=$(echo "$page" | sed -n 's/.*"realtime":{"key":"\([^"]*\)".*/\1/p')
host=${BASE#https://}; host=${host#http://}
if [ -n "$key" ]; then
  ws=$(curl -s -o /dev/null -w '%{http_code}' --max-time 5 --http1.1 \
    -H 'Connection: Upgrade' -H 'Upgrade: websocket' -H 'Sec-WebSocket-Version: 13' \
    -H 'Sec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==' -H "Origin: $BASE" "$BASE/app/$key?protocol=7")
  [ "$ws" = 101 ] && ok "WebSocket de Reverb por el túnel ($host)" || ko "WebSocket respondió $ws (las pantallas sondearán)"
else
  ko "la página no trae configuración de Reverb"
fi

headers=$(curl -sI --max-time 10 "$BASE/organizar")
echo "$headers" | grep -qi '^x-content-type-options: nosniff' && echo "$headers" | grep -qi '^content-security-policy:' &&
  ok "encabezados de seguridad (nosniff + CSP)" || ko "faltan encabezados de seguridad"

exit $fail
