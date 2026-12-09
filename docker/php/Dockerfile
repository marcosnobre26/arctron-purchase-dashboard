FROM php:8.3-fpm

# System packages required to build the PHP extensions below.
RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libpq-dev \
        libicu-dev \
    && docker-php-ext-install -j"$(nproc)" \
        pdo \
        pdo_pgsql \
        intl \
        opcache \
    && rm -rf /var/lib/apt/lists/*

# Composer.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Development-friendly Opcache settings.
COPY docker/php/conf.d/opcache.ini /usr/local/etc/php/conf.d/opcache.ini

CMD ["php-fpm"]
