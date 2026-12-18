#!/bin/sh
# Container start-up: wait for MySQL, prepare Laravel, then run the main command.
set -e

if [ -z "$APP_KEY" ]; then
    echo "ERROR: APP_KEY is not set. Run: php artisan key:generate --show  (and put it in .env)" >&2
    exit 1
fi

if [ "$DB_CONNECTION" = "mysql" ]; then
    echo "Waiting for MySQL at ${DB_HOST}:${DB_PORT:-3306}..."
    # Plain PHP check (no mysql client needed in the image).
    php -r '
        $dsn = sprintf("mysql:host=%s;port=%s", getenv("DB_HOST"), getenv("DB_PORT") ?: 3306);
        for ($i = 0; $i < 60; $i++) {
            try { new PDO($dsn, getenv("DB_USERNAME"), getenv("DB_PASSWORD")); exit(0); }
            catch (PDOException $e) { sleep(1); }
        }
        fwrite(STDERR, "ERROR: MySQL did not answer after 60s.\n");
        exit(1);
    '
fi

# Only the web container runs migrations (RUN_MIGRATIONS=true), not the scheduler.
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache

# Caches above were written as root: give them back to Apache's user.
chown -R www-data:www-data storage bootstrap/cache

exec "$@"
