#!/bin/sh
set -e

cd /var/www/html

# Générer .env depuis les variables d'environnement du conteneur (source unique :
# le serveur web intégré ne reçoit pas les variables du processus comme l'CLI artisan).
if [ ! -f .env ]; then
    env | grep -E '^(APP_NAME|APP_ENV|APP_KEY|APP_DEBUG|APP_URL|LOG_CHANNEL|DB_CONNECTION|DB_URL|DATABASE_URL|DB_HOST|DB_PORT|DB_DATABASE|DB_USERNAME|DB_PASSWORD|DB_SSLMODE|SESSION_DRIVER|SESSION_LIFETIME|BROADCAST_CONNECTION|FILESYSTEM_DISK|QUEUE_CONNECTION|CACHE_STORE|JWT_SECRET|JWT_ACCESS_TTL_MINUTES|REFRESH_TOKEN_TTL_DAYS|AUTH_COOKIE_SECURE|AUTH_COOKIE_SAME_SITE|FRONTEND_URL|CAREHUB_SEED_DEMO|PAYMENTS_PROVIDER|FEDAPAY_SECRET_KEY|FEDAPAY_WEBHOOK_SECRET|FEDAPAY_ENVIRONMENT|FEDAPAY_BASE_URL|KKIAPAY_PUBLIC_KEY|KKIAPAY_SECRET_KEY|KKIAPAY_WEBHOOK_SECRET|KKIAPAY_SANDBOX|KKIAPAY_BASE_URL)=' > .env || cp .env.example .env
fi

# Diagnostic sans secret : la présence d'une URL de base conditionne la connexion.
if [ -n "${DB_URL:-}" ] || [ -n "${DATABASE_URL:-}" ]; then
    echo "[carehub] configuration de la base via URL détectée"
fi
if [ -n "${FEDAPAY_SECRET_KEY:-}" ]; then
    echo "[carehub] FEDAPAY_SECRET_KEY détectée (environnement: ${FEDAPAY_ENVIRONMENT:-sandbox})"
fi

# Une clé fournie par la plateforme (ex. Render generateValue : base64 256 bits
# sans le préfixe Laravel) est normalisée plutôt que régénérée à chaque démarrage.
if grep -q '^APP_KEY=[A-Za-z0-9+/]\{43,\}=$' .env && ! grep -q '^APP_KEY=base64:' .env; then
    sed -i 's/^APP_KEY=/APP_KEY=base64:/' .env
fi

# Générer la clé applicative si elle est absente (premier démarrage local).
if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --force --no-interaction
fi

# Migrations avec attente de la base (réessaie jusqu'à ~60 s :
# fonctionne en local via DB_HOST=db comme en production via DATABASE_URL).
echo "[carehub] migrations…"
attempt=1
until php artisan migrate --force --no-interaction; do
    if [ "$attempt" -ge 30 ]; then
        echo "[carehub] base injoignable après 30 tentatives, abandon." >&2
        exit 1
    fi
    attempt=$((attempt + 1))
    sleep 2
done

if [ "${CAREHUB_SEED_DEMO:-false}" = "true" ]; then
    echo "[carehub] seed démo…"
    php artisan db:seed --force --no-interaction
fi

exec "$@"
