# Development image for the Laravel API (apps/api).
#
# This deliberately runs `php artisan serve` rather than php-fpm+nginx --
# the simplest option that's safe to document (spec §52) for local
# development. Production needs a real php-fpm+nginx (or equivalent) setup;
# that's tracked as a Phase 13 (production hardening) task, not silently
# assumed to be this image -- see docs/deployment.md.
FROM php:8.3-cli-alpine

RUN apk add --no-cache \
        postgresql-dev \
        git \
        unzip \
        $PHPIZE_DEPS \
    && docker-php-ext-install pdo pdo_pgsql pgsql bcmath pcntl posix \
    && apk del $PHPIZE_DEPS

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-scripts --no-autoloader --prefer-dist

COPY . .
RUN composer dump-autoload --optimize --no-interaction

EXPOSE 8000

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
