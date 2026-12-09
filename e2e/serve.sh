#!/usr/bin/env bash
# Servidor para las pruebas E2E: app real (simulador de Pey) + Reverb, con su propia base SQLite.
# Las variables de entorno ganan sobre .env (Dotenv inmutable).
set -euo pipefail
cd "$(dirname "$0")/.."

DB="$PWD/database/e2e.sqlite"
export APP_ENV=e2e APP_DEBUG=false LOG_LEVEL=warning APP_URL="http://127.0.0.1:7289"
export DB_CONNECTION=sqlite DB_DATABASE="$DB" QUEUE_CONNECTION=sync CACHE_STORE=database SESSION_DRIVER=array
export PEY_MODE=simulator PEY_API_KEY= PEY_WEBHOOK_SECRET= MODEL_API_KEY= AGENT_MODEL=scripted PEY_CODI=auto
export ADMIN_TOKEN="e2e-token-cuadra-123456" CUADRA_PAY_RATE_PER_MINUTE=10000 CUADRA_PUSH_PER_PHONE=1000
export BROADCAST_CONNECTION=reverb REVERB_APP_ID=cuadra-e2e REVERB_APP_KEY=cuadra-e2e-key REVERB_APP_SECRET=cuadra-e2e-secret
export REVERB_HOST=127.0.0.1 REVERB_PORT=7288 REVERB_SCHEME=http
export REVERB_PUBLIC_HOST=127.0.0.1 REVERB_PUBLIC_PORT=7288 REVERB_PUBLIC_SCHEME=http
export PHP_CLI_SERVER_WORKERS=8

rm -f "$DB" "$DB-wal" "$DB-shm" && touch "$DB"
php artisan config:clear -q
php artisan migrate --force -q

trap 'kill 0' EXIT INT TERM
php artisan reverb:start --host=127.0.0.1 --port=7288 &
php artisan serve --no-reload --host=127.0.0.1 --port=7289 &
# El scheduler vence apartados (cada 5 s) y concilia (cada 30 s), como en producción.
php artisan schedule:work &
wait
