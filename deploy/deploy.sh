#!/usr/bin/env bash
# Despliega Cuadra en el homelab: copia las fuentes, construye la imagen allá y reinicia.
#   deploy/deploy.sh [destino-ssh] [--sync-env]
#     destino-ssh  por defecto franciscodlx@nitro-lab
#     --sync-env   copia TU .env local al servidor (~/cuadra/.env, permisos 600). Úsalo al pasar a
#                  modo live o al poner MODEL_API_KEY; nunca se imprime su contenido. Las variables
#                  fijas del despliegue (APP_URL, REVERB_*) las impone compose.yaml.
# La primera vez, si no hay .env en el servidor, se crea uno en modo simulador con secretos nuevos.
set -euo pipefail
TARGET="franciscodlx@nitro-lab"
SYNC_ENV=false
for arg in "$@"; do
  case "$arg" in
    --sync-env) SYNC_ENV=true ;;
    *) TARGET="$arg" ;;
  esac
done
cd "$(dirname "$0")/.."

echo "→ copiando fuentes a $TARGET:~/cuadra/src"
git ls-files -co --exclude-standard | grep -vE '^(tests|e2e|docs)/' | tar czf - -T - |
  ssh "$TARGET" 'rm -rf ~/cuadra/src && mkdir -p ~/cuadra/src && tar xzf - -C ~/cuadra/src'

if $SYNC_ENV; then
  [ -f .env ] || { echo "No hay .env local"; exit 1; }
  echo "→ copiando .env local al servidor (permisos 600)"
  ssh "$TARGET" 'umask 077; cat > ~/cuadra/.env' < .env
fi

echo "→ construyendo y levantando"
ssh "$TARGET" bash -s <<'REMOTE'
set -euo pipefail
cd ~/cuadra
if [ ! -f .env ]; then
  umask 077
  {
    echo "APP_KEY=base64:$(openssl rand -base64 32)"
    echo "ADMIN_TOKEN=$(openssl rand -hex 24)"
    echo "PEY_MODE=simulator"
    echo "AGENT_MODEL=scripted"
    echo "REVERB_APP_ID=cuadra"
    echo "REVERB_APP_KEY=$(openssl rand -hex 16)"
    echo "REVERB_APP_SECRET=$(openssl rand -hex 24)"
  } > .env
  echo "  .env creado en modo simulador. Tu ADMIN_TOKEN: ssh al servidor y 'grep ADMIN_TOKEN ~/cuadra/.env'"
fi
docker compose -f src/deploy/compose.yaml up -d --build --remove-orphans
for i in $(seq 1 60); do
  if curl -sf http://127.0.0.1:7280/healthz >/dev/null; then
    echo "  arriba: $(curl -s http://127.0.0.1:7280/healthz)"
    docker compose -f src/deploy/compose.yaml ps --format '  {{.Service}}: {{.Status}}'
    docker image prune -f >/dev/null
    exit 0
  fi
  sleep 2
done
echo "  no respondió; últimos logs:"; docker compose -f src/deploy/compose.yaml logs --tail 50 web; exit 1
REMOTE

echo "→ público: $(curl -s -o /dev/null -w '%{http_code}' https://cuadra.franciscodlx.dev/healthz) en https://cuadra.franciscodlx.dev/healthz"
