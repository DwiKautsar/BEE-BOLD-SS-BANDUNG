#!/bin/sh
set -e

mkdir -p /tmp/laravel/views /tmp/laravel/cache

export APP_ENV="${APP_ENV:-production}"
export APP_DEBUG="${APP_DEBUG:-false}"
export LOG_CHANNEL="${LOG_CHANNEL:-stderr}"
export SESSION_DRIVER="${SESSION_DRIVER:-cookie}"
export CACHE_STORE="${CACHE_STORE:-array}"
export QUEUE_CONNECTION="${QUEUE_CONNECTION:-sync}"
export VIEW_COMPILED_PATH="${VIEW_COMPILED_PATH:-/tmp/laravel/views}"
export DB_CONNECTION="${DB_CONNECTION:-sqlite}"

# Generate ephemeral APP_KEY if not configured in Vercel Environment Variables
if [ -z "$APP_KEY" ]; then
    APP_KEY="$(php -r 'echo "base64:".base64_encode(random_bytes(32));')"
    export APP_KEY
    echo "[WARN] APP_KEY tidak disetel; menggunakan kunci sementara (ephemeral). Set APP_KEY permanen di Vercel Environment Variables." >&2
fi

if [ "$DB_CONNECTION" = "sqlite" ]; then
    export DB_DATABASE="${DB_DATABASE:-/tmp/database.sqlite}"

    if [ ! -f "$DB_DATABASE" ]; then
        mkdir -p "$(dirname "$DB_DATABASE")"
        cp /app/database/seed-template.sqlite "$DB_DATABASE"
        php artisan db:seed --force --no-interaction
    fi
fi

exec frankenphp run --config /etc/caddy/Caddyfile --adapter caddyfile
