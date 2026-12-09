# syntax=docker/dockerfile:1
# Imagen única de Cuadra (contexto = raíz del repo):  docker build -t cuadra .
# El mismo binario corre los 4 roles del compose: web (FrankenPHP), worker (cola), scheduler y reverb.

# 1) Web compilada (React + Vite). El typecheck y las pruebas corren en CI, no aquí.
FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci --ignore-scripts --no-audit --no-fund
COPY vite.config.ts tsconfig.json ./
COPY resources resources
RUN npx vite build

# 2) Dependencias PHP de producción.
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

# 3) Runtime: FrankenPHP (Caddy + PHP 8.4), sin Node ni Composer.
FROM dunglas/frankenphp:1-php8.4-bookworm
RUN install-php-extensions pdo_sqlite intl pcntl opcache bcmath \
  && useradd --uid 1000 --create-home cuadra \
  && mkdir -p /var/lib/cuadra \
  && chown -R cuadra:cuadra /var/lib/cuadra /data /config
COPY deploy/php.ini /usr/local/etc/php/conf.d/zz-cuadra.ini
COPY deploy/Caddyfile /etc/frankenphp/Caddyfile
COPY --chmod=755 deploy/entrypoint.sh /usr/local/bin/cuadra
WORKDIR /app
COPY --from=vendor --chown=cuadra:cuadra /app /app
COPY --from=assets --chown=cuadra:cuadra /app/public/build /app/public/build
ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr \
    DB_CONNECTION=sqlite DB_DATABASE=/var/lib/cuadra/cuadra.sqlite \
    QUEUE_CONNECTION=database CACHE_STORE=database SESSION_DRIVER=array
USER cuadra
VOLUME ["/var/lib/cuadra"]
EXPOSE 7280
HEALTHCHECK --interval=15s --timeout=3s --start-period=20s \
  CMD php -r 'exit(@file_get_contents("http://127.0.0.1:7280/healthz") ? 0 : 1);'
ENTRYPOINT ["cuadra"]
CMD ["web"]
