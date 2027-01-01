# Local runtime image for quality/security scanning, not a deployment artifact.
FROM php:8.5-cli
RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq-dev libpng-dev libjpeg-dev libwebp-dev libfreetype6-dev libicu-dev libzip-dev unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql gd intl exif zip opcache \
    && pecl install redis-6.2.0 && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2.11.4 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY apps/api/ ./
RUN composer validate --strict \
    && composer install --no-dev --prefer-dist --no-interaction --no-scripts --optimize-autoloader \
    && composer check-platform-reqs --no-dev \
    && mkdir -p var/cache var/log \
    && chown -R www-data:www-data var
USER www-data
CMD ["php", "-S", "0.0.0.0:8000", "-t", "public", "public/index.php"]
