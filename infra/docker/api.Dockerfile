# Stage 1: Build PHP dependencies
FROM php:8.3-fpm AS builder

RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq-dev \
    libpng-dev \
    libjpeg-dev \
    libwebp-dev \
    libfreetype6-dev \
    libexif-dev \
    libicu-dev \
    libzip-dev \
    zip \
    unzip \
    git \
    curl \
    && docker-php-ext-configure gd \
        --with-freetype \
        --with-jpeg \
        --with-webp \
    && docker-php-ext-install -j$(nproc) \
        pdo_pgsql \
        pgsql \
        opcache \
        intl \
        exif \
        gd \
        zip \
    && pecl install redis \
    && docker-php-ext-enable redis

COPY --from=composer:2.7 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock symfony.lock ./

RUN composer install --no-dev --no-interaction --optimize-autoloader --no-scripts

COPY . .

RUN mkdir -p var/cache var/log var/sessions \
    && chown -R www-data:www-data var public \
    && php bin/console cache:warmup --env=prod --no-debug

# Stage 2: Minimal runtime
FROM php:8.3-fpm-alpine AS runtime

RUN apk add --no-cache \
    postgresql-dev \
    libpng-dev \
    libjpeg-turbo-dev \
    libwebp-dev \
    freetype-dev \
    libexif-dev \
    icu-dev \
    libzip-dev \
    fcgi \
    curl \
    && docker-php-ext-configure gd \
        --with-freetype \
        --with-jpeg \
        --with-webp \
    && docker-php-ext-install -j$(nproc) \
        pdo_pgsql \
        pgsql \
        opcache \
        intl \
        exif \
        gd \
        zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del postgresql-dev libpng-dev libjpeg-turbo-dev libwebp-dev freetype-dev libexif-dev icu-dev libzip-dev

COPY --from=builder /var/www/html /var/www/html

COPY infra/docker/php.ini /usr/local/etc/php/conf.d/99-lume.ini

RUN mkdir -p /var/www/html/var/cache /var/www/html/var/log /var/www/html/var/sessions \
    && chown -R www-data:www-data /var/www/html/var /var/www/html/public \
    && chmod -R 775 /var/www/html/var

COPY --from=builder /usr/local/etc/php-fpm.d/www.conf /usr/local/etc/php-fpm.d/www.conf
RUN sed -i 's/^listen = .*/listen = 9000/' /usr/local/etc/php-fpm.d/www.conf \
    && sed -i 's/^user = .*/user = www-data/' /usr/local/etc/php-fpm.d/www.conf \
    && sed -i 's/^group = .*/group = www-data/' /usr/local/etc/php-fpm.d/www.conf

RUN echo '#!/bin/sh\n\
set -e\n\
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration --env=prod\n\
php bin/console cache:warmup --env=prod --no-debug\n\
php bin/console cache:clear --env=prod --no-debug\n\
exec php-fpm\n\
' > /usr/local/bin/docker-entrypoint.sh \
    && chmod +x /usr/local/bin/docker-entrypoint.sh

HEALTHCHECK --interval=15s --timeout=5s --start-period=30s --retries=3 \
    CMD SCRIPT_NAME=/api/health SCRIPT_FILENAME=/api/health REQUEST_METHOD=GET cgi-fcgi -bind -connect 127.0.0.1:9000 || exit 1

USER www-data

EXPOSE 9000

ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
