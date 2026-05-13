#!/usr/bin/env bash
set -e

cd /var/www/html

if [ ! -f composer.json ]; then
    if [ "${BOOTSTRAP_LARAVEL:-false}" = "true" ]; then
        echo "[entrypoint] No Laravel project detected — bootstrapping laravel/laravel into /var/www/html"
        composer create-project --no-interaction --prefer-dist 'laravel/laravel:^10.0' /tmp/laravel
        cp -a /tmp/laravel/. /var/www/html/
        rm -rf /tmp/laravel
    else
        echo "[entrypoint] Waiting for another container to bootstrap /var/www/html..."
        while [ ! -f composer.json ]; do sleep 1; done
        echo "[entrypoint] composer.json appeared, continuing"
    fi
fi

# Install dependencies when vendor/ is missing (e.g. fresh git clone — vendor/
# isn't tracked). Only the BOOTSTRAP_LARAVEL container actually runs the
# install; siblings (queue worker) wait so they don't race on the shared volume.
if [ ! -f vendor/autoload.php ]; then
    if [ "${BOOTSTRAP_LARAVEL:-false}" = "true" ]; then
        echo "[entrypoint] vendor/ missing — running composer install"
        composer install --no-interaction --prefer-dist --no-progress
    else
        echo "[entrypoint] Waiting for vendor/autoload.php..."
        while [ ! -f vendor/autoload.php ]; do sleep 1; done
        echo "[entrypoint] vendor/ ready, continuing"
    fi
fi

if [ ! -f .env ]; then
    cp .env.example .env
fi

# Wire env defaults from compose into .env (idempotent)
set_env() {
    local key="$1"
    local value="$2"
    if grep -qE "^${key}=" .env; then
        sed -i "s|^${key}=.*|${key}=${value}|" .env
    else
        echo "${key}=${value}" >> .env
    fi
}

set_env DB_CONNECTION "pgsql"
set_env DB_HOST "postgres"
set_env DB_PORT "5432"
set_env DB_DATABASE "${DB_DATABASE:-laravel}"
set_env DB_USERNAME "${DB_USERNAME:-laravel}"
set_env DB_PASSWORD "${DB_PASSWORD:-secret}"
set_env LOG_CHANNEL "stack"
set_env LOG_STACK "single,logstash"
set_env LOGSTASH_HOST "${LOGSTASH_HOST:-logstash}"
set_env LOGSTASH_PORT "${LOGSTASH_PORT:-5000}"
set_env QUEUE_CONNECTION "${QUEUE_CONNECTION:-database}"

if ! grep -qE '^APP_KEY=base64:' .env; then
    php artisan key:generate --force || true
fi

mkdir -p storage/logs storage/framework/{cache,sessions,views} bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true
chmod -R ug+rwX storage bootstrap/cache 2>/dev/null || true

exec "$@"
