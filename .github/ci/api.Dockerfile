# Local runtime image for quality/security scanning, not a deployment artifact.
# Builder tools never enter the final runtime. Alpine avoids the known unfixed
# Debian base-image vulnerabilities; Trivy still verifies the actual result.
FROM php:8.6.1-cli-alpine@sha256:f8de47c5fe9444c5f58d92e16955465c31a6fe7667e0324eaf6d72ac8e54905a AS base
RUN apk upgrade --no-cache \
    && apk add --no-cache libpq libpng libjpeg-turbo libwebp freetype icu-libs icu-data-full libzip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS postgresql-dev libpng-dev libjpeg-turbo-dev libwebp-dev freetype-dev icu-dev libzip-dev linux-headers \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j1 pdo_pgsql pgsql gd intl exif zip \
    && php -r 'exit(extension_loaded("Zend OPcache") ? 0 : 1);' \
    && pecl install redis-6.4.0 && docker-php-ext-enable redis \
    && apk del .build-deps \
    && rm -rf /tmp/pear

FROM base AS build
COPY --from=composer:2.11.4@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY apps/api/ ./
RUN composer validate --strict \
    && composer install --no-dev --prefer-dist --no-interaction --no-scripts --optimize-autoloader \
    && composer check-platform-reqs --no-dev

FROM base
# Production runtime receives configuration through the environment; no .env is baked into the image.
ENV APP_ENV=prod APP_DEBUG=0 APP_RUNTIME_OPTIONS="{\"disable_dotenv\":true}"
WORKDIR /app
COPY --from=build /app ./
RUN mkdir -p var/cache var/log && chown -R www-data:www-data var
USER www-data
CMD ["php", "-d", "variables_order=EGPCS", "-S", "0.0.0.0:8000", "-t", "public", "public/index.php"]
