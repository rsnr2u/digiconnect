# Production image for the Laravel API (apps/api) -- Phase 13 production
# hardening. `api.Dockerfile` (dev) runs `php artisan serve`, Laravel's
# single-threaded dev server; this runs php-fpm, meant to sit behind a
# real web server (see infrastructure/docker/nginx/ and
# docker-compose.prod.yml) -- the gap docs/deployment.md flagged since
# Phase 1.
#
# Multi-stage: the build stage has Composer and dev tooling; the runtime
# stage ships only the production autoloader (`--no-dev`) and app code,
# no Composer binary or cache.

FROM php:8.3-cli-alpine AS build

RUN apk add --no-cache postgresql-dev git unzip $PHPIZE_DEPS \
    && docker-php-ext-install pdo pdo_pgsql pgsql bcmath pcntl posix \
    && apk del $PHPIZE_DEPS

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-dev --no-scripts --no-autoloader --prefer-dist

COPY . .
RUN composer dump-autoload --optimize --no-dev --no-interaction \
    && rm -rf tests .git

FROM php:8.3-fpm-alpine AS runtime

RUN apk add --no-cache postgresql-dev $PHPIZE_DEPS \
    && docker-php-ext-install pdo pdo_pgsql pgsql bcmath pcntl posix opcache \
    && apk del $PHPIZE_DEPS

# A real production opcache config -- the dev image never sets this
# (php-cli doesn't share opcache across requests the way php-fpm's
# persistent workers do, so it wasn't relevant there).
RUN { \
        echo 'opcache.enable=1'; \
        echo 'opcache.validate_timestamps=0'; \
        echo 'opcache.max_accelerated_files=20000'; \
        echo 'opcache.memory_consumption=256'; \
    } > /usr/local/etc/php/conf.d/opcache-prod.ini

WORKDIR /var/www/html
COPY --from=build /var/www/html .

# php-fpm's own www-data user (already exists in the php-fpm base image)
# needs to own storage/bootstrap-cache -- Laravel writes logs, compiled
# views (unused here, but framework-required paths), and cache files
# there at runtime.
RUN chown -R www-data:www-data storage bootstrap/cache

# Deliberately NOT `USER www-data` here -- this base image's own
# php-fpm master process is designed to start as root and drop each
# worker process to www-data itself (via the pool config's own
# `user`/`group` directives), the standard docker-library/php pattern.
# Setting USER here doesn't add security (the master process still needs
# to bind port 9000 and fork workers) and actively breaks that
# mechanism -- confirmed live: it produced a real
# "'user' directive is ignored when FPM is not running as root" notice
# in a genuinely running container, not a theoretical concern.

# Lives inside apps/api/ (not infrastructure/docker/, unlike this
# Dockerfile itself) -- COPY resolves paths against the build CONTEXT
# (`./apps/api`, see docker-compose.prod.yml), not the Dockerfile's own
# directory. Found the hard way: a first attempt referencing
# infrastructure/docker/api-entrypoint.sh failed the build with "file
# not found in build context" the moment this image was actually built,
# not assumed to work from reading the Dockerfile alone.
COPY docker-entrypoint.sh /usr/local/bin/api-entrypoint.sh

EXPOSE 9000

ENTRYPOINT ["/usr/local/bin/api-entrypoint.sh"]
CMD ["php-fpm"]
