#!/usr/bin/env bash
# Prueba de carga de punta a punta, local y sin dinero: la imagen de producción en simulador + k6.
# Al final espera a que la cola entregue todo y corre `cuadra:audit`: cada cargo una vez, ningún lugar de más.
#   deploy/load/run.sh                         # 10 abonos/s + 5 apartados/s + 1 pago sin dueño/s + 150 pantallas, 30 s
#   RATE=25 VUS=300 DURATION=60s deploy/load/run.sh
#   KEEP=1 deploy/load/run.sh                  # deja el stack arriba en http://127.0.0.1:7286
set -euo pipefail
cd "$(dirname "$0")/../.."
P=cuadra-carga
C=(docker compose -p "$P" -f deploy/compose.yaml -f deploy/load/compose.load.yaml)
TOKEN="carga-$(openssl rand -hex 12)"

umask 077
cat > deploy/load/.env.load <<ENV
APP_KEY=base64:$(openssl rand -base64 32)
ADMIN_TOKEN=$TOKEN
PEY_MODE=simulator
AGENT_MODEL=scripted
CUADRA_PAY_RATE_PER_MINUTE=1000000
CUADRA_PUSH_PER_PHONE=1000000
LOG_LEVEL=warning
REVERB_APP_ID=cuadra
REVERB_APP_KEY=$(openssl rand -hex 16)
REVERB_APP_SECRET=$(openssl rand -hex 24)
ENV
umask 022

cleanup() { [ "${KEEP:-0}" = 1 ] || "${C[@]}" down -v --remove-orphans >/dev/null 2>&1 || true; rm -f deploy/load/.env.load; }
trap cleanup EXIT

echo "→ levantando la imagen de producción en simulador (4 workers)"
CUADRA_PUBLIC_URL=http://127.0.0.1:7286 "${C[@]}" up -d --build --scale worker=4 >/dev/null
for _ in $(seq 1 60); do curl -sf http://127.0.0.1:7286/healthz >/dev/null && break; sleep 2; done

echo "→ k6: cobranza, taller con cupo escaso, pagos sin dueño y pantallas"
set +e
docker run --rm -i --network "${P}_default" \
  -e BASE=http://web:7280 -e TOKEN="$TOKEN" -e RATE="${RATE:-10}" -e SEAT_RATE="${SEAT_RATE:-5}" -e STRAY_RATE="${STRAY_RATE:-1}" \
  -e SEATS="${SEATS:-30}" -e VUS="${VUS:-150}" -e DURATION="${DURATION:-30s}" grafana/k6 run --quiet - < deploy/load/carga.js
K6=$?
set -e

count_jobs() {
  "${C[@]}" exec -T web php -r 'echo (new PDO("sqlite:".getenv("DB_DATABASE")))->query("select count(*) from jobs")->fetchColumn();' 2>/dev/null | tr -dc '0-9'
}
echo "→ esperando a que la cola entregue todos los avisos"
start=$(date +%s)
for _ in $(seq 1 180); do
  [ "$(count_jobs)" = 0 ] && break
  sleep 1
done
echo "  cola vacía $(( $(date +%s) - start )) s después de la carga"

echo "→ auditoría de consistencia"
set +e
"${C[@]}" exec -T web php artisan cuadra:audit
AUDIT=$?
exit $(( K6 != 0 || AUDIT != 0 ))
