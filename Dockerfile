# syntax=docker/dockerfile:1
ARG PHP_VERSION=8.5
FROM composer:2 AS composer

FROM php:${PHP_VERSION}-cli-alpine AS base
RUN apk add --no-cache git unzip \
    && docker-php-ext-install pcntl > /dev/null
COPY --from=composer /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_HOME=/tmp/composer \
    COMPOSER_NO_INTERACTION=1
RUN echo "memory_limit=-1" > /usr/local/etc/php/conf.d/upgrade-scout.ini
WORKDIR /app

# Runtime image: only what a scan needs.
FROM base AS runtime
COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist
# Every analysis tool has its own Composer project: nothing of the scanner leaks into a scan.
COPY tools tools
RUN for tool in tools/*; do composer install --working-dir="$tool" --no-dev --prefer-dist --no-progress || exit 1; done
COPY bin bin
COPY src src
COPY resources resources
RUN composer dump-autoload --optimize --no-dev \
    && mkdir -p /project /out /work && chmod 0777 /out /work
ENTRYPOINT ["php", "/app/bin/upgrade-scout"]
CMD ["scan", "/project", "--output=/out"]
