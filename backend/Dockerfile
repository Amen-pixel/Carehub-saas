FROM php:8.4-cli

# Extensions requises par Laravel + PostgreSQL/SQLite (tests) + Zip (Composer)
RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libpq-dev libsqlite3-dev libzip-dev postgresql-client \
    && docker-php-ext-install pdo_pgsql pdo_sqlite bcmath zip pcntl \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Dépendances d'abord (cache de layer Docker)
COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-scripts

COPY . .
RUN composer dump-autoload --optimize \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chmod -R 777 storage bootstrap/cache

COPY entrypoint.sh /usr/local/bin/carehub-entrypoint
RUN chmod +x /usr/local/bin/carehub-entrypoint

EXPOSE 8000
ENTRYPOINT ["carehub-entrypoint"]
CMD ["sh", "-c", "php artisan serve --host=0.0.0.0 --port=${PORT:-8000}"]
