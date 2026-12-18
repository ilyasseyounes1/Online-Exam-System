# syntax=docker/dockerfile:1

# ── Stage 1: build CSS/JS with Vite ─────────────────────────────
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

# ── Stage 2: install PHP dependencies (no dev packages) ─────────
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader
COPY . .
# --no-scripts: this image has no pdo_mysql; package:discover runs in the final stage.
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative --no-scripts

# ── Stage 3: final image (PHP + Apache) ─────────────────────────
FROM php:8.3-apache AS app

# PHP extensions the app needs: MySQL driver + OPcache for speed.
# (Both compile from PHP's own sources: no extra system packages needed.)
RUN docker-php-ext-install pdo_mysql opcache

COPY docker/php.ini /usr/local/etc/php/conf.d/app.ini
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
RUN a2enmod rewrite headers

WORKDIR /var/www/html
COPY --from=vendor /app /var/www/html
COPY --from=assets /app/public/build /var/www/html/public/build

# Register Laravel packages, then let Apache write logs, cache and sessions.
RUN php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

COPY docker/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

EXPOSE 80
ENTRYPOINT ["entrypoint"]
CMD ["apache2-foreground"]
