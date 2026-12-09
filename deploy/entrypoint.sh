#!/bin/sh
# Un rol por contenedor: web | worker | scheduler | reverb. Cualquier otro argumento va a artisan.
set -eu
role="${1:-web}"
cd /app
# SQLite necesita el archivo: la primera vez el volumen llega vacío.
[ "${DB_CONNECTION:-}" = sqlite ] && [ -n "${DB_DATABASE:-}" ] && [ ! -f "$DB_DATABASE" ] && touch "$DB_DATABASE"

case "$role" in
  web)
    php artisan cuadra:preflight
    php artisan migrate --force --no-interaction
    php artisan optimize
    exec frankenphp run --config /etc/frankenphp/Caddyfile
    ;;
  worker)
    php artisan optimize
    exec php artisan queue:work --tries=3 --timeout=60 --sleep=1 --max-time=3600
    ;;
  scheduler)
    php artisan optimize
    exec php artisan schedule:work
    ;;
  reverb)
    php artisan optimize
    exec php artisan reverb:start --host=0.0.0.0 --port=8080
    ;;
  *)
    exec php artisan "$@"
    ;;
esac
