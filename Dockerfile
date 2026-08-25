# NOTE: this image builds the app (composer install --no-dev inside the
# image); it does not run migrations or seeders on its own. Run those with
# `docker compose exec app php artisan migrate --seed` after `docker compose
# up`, or add them to a startup script if you want them automatic.
FROM php:8.3-cli-alpine

# System packages + PHP extensions this app needs:
#   pdo_mysql - talks to the `db` service (MySQL)
#   bcmath    - OrderService's precise money math (bcmul/bcadd on prices)
#   pcntl     - signal handling for `queue:work` (graceful stop/restart)
#   mbstring  - required by the Laravel framework itself
# $PHPIZE_DEPS (autoconf, gcc, make, ...) and oniguruma-dev (mbstring's regex
# engine) are only needed to *compile* these extensions, so the whole thing
# is done as one layer and the build deps are removed again at the end to
# keep the final image smaller.
RUN apk add --no-cache --virtual .build-deps $PHPIZE_DEPS oniguruma-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql bcmath pcntl mbstring \
    && apk del .build-deps

# Composer itself, copied straight out of its official image rather than a
# curl-a-script-and-run-it install.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY . .

RUN composer install --no-dev --optimize-autoloader --no-interaction --no-progress

EXPOSE 8000

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
