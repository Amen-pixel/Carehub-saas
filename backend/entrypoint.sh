#!/bin/sh
set -e

cd /var/www/html

# Générer .env depuis les variables d'environnement du conteneur (source unique :
# le serveur web intégré ne reçoit pas les variables du processus comme l'CLI artisan).
if [ ! -f .env ]; then
    env | grep -E '^(APP_NAME|APP_ENV|APP_DEBUG|APP_URL|LOG_CHANNEL|DB_CONNECTION|DB_HOST|DB_PORT|DB_DATABASE|DB_USERNAME|DB_PASSWORD|SESSION_DRIVER|SESSION_LIFETIME|BROADCAST_CONNECTION|FILESYSTEM_DISK|QUEUE_CONNECTION|CACHE_STORE|JWT_SECRET|JWT_ACCESS_TTL_MINUTES|REFRESH_TOKEN_TTL_DAYS|AUTH_COOKIE_SECURE|FRONTEND_URL|CAREHUB_SEED_DEMO)=' > .env || cp .env.example .env
fi

# Générer la clé applicative si elle est absente (premier démarrage).
if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --force --no-interaction
fi

# Attendre PostgreSQL (le healthcheck Compose suffit en général, ceinture + bretelles).
DB_HOST_VALUE="${DB_HOST:-db}"
DB_PORT_VALUE="${DB_PORT:-5432}"
echo "[carehub] attente de PostgreSQL sur ${DB_HOST_VALUE}:${DB_PORT_VALUE}…"
for i in $(seq 1 30); do
    if pg_isready -h "$DB_HOST_VALUE" -p "$DB_PORT_VALUE" >/dev/null 2>&1; then
        break
    fi
    sleep 2
done

echo "[carehub] migrations…"
php artisan migrate --force --no-interaction

if [ "${CAREHUB_SEED_DEMO:-false}" = "true" ]; then
    echo "[carehub] seed démo…"
    php artisan db:seed --force --no-interaction
fi

exec "$@"
