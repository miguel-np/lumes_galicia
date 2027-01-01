# Local runtime image for quality/security scanning, not a deployment artifact.
# Builder tools never enter the final runtime. Alpine avoids the known unfixed
# Debian base-image vulnerabilities; Trivy still verifies the actual result.
# PHP 8.6 images no longer include the PECL executable; compile the pinned
# upstream PhpRedis release using PHP's supported phpize toolchain.
FROM php:8.6.1-cli-alpine@sha256:f8de47c5fe9444c5f58d92e16955465c31a6fe7667e0324eaf6d72ac8e54905a AS base
RUN apk upgrade --no-cache \
    && apk add --no-cache libpq libpng libjpeg-turbo libwebp libwebpdemux libwebpmux freetype icu-libs icu-data-full libzip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS postgresql-dev libpng-dev libjpeg-turbo-dev libwebp-dev freetype-dev icu-dev libzip-dev linux-headers \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j1 pdo_pgsql pgsql gd intl exif zip \
    && php -r 'exit(extension_loaded("Zend OPcache") ? 0 : 1);' \
    && wget -O /tmp/redis-6.4.0.tgz https://pecl.php.net/get/redis-6.4.0.tgz \
    && echo "d57629a0f312a0b5e6ff7c8b68c57774c743904682ee0e7ac13a2f050cd1a97a  /tmp/redis-6.4.0.tgz" | sha256sum -c - \
    && tar -xzf /tmp/redis-6.4.0.tgz -C /tmp redis-6.4.0 \
    && (cd /tmp/redis-6.4.0 && phpize && ./configure --with-php-config=/usr/local/bin/php-config && make -j1 && make install) \
    && docker-php-ext-enable redis \
    && php -r 'exit(phpversion("redis") === "6.4.0" ? 0 : 1);' \
    && rm -rf /tmp/redis-6.4.0 /tmp/redis-6.4.0.tgz \
    && apk del .build-deps \
    && php -r 'foreach (["pdo_pgsql", "pgsql", "gd", "intl", "exif", "zip", "Zend OPcache", "redis"] as $extension) { if (!extension_loaded($extension)) { fwrite(STDERR, "Missing runtime extension: " . $extension . PHP_EOL); exit(1); } } exit((gd_info()["WebP Support"] ?? false) && phpversion("redis") === "6.4.0" ? 0 : 1);'

FROM base AS development
COPY --from=composer:2.11.4@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e /usr/bin/composer /usr/bin/composer
WORKDIR /app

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
