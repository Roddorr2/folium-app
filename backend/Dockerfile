# ==============================================================================
# Folium SIGB Backend — Production Dockerfile (FrankenPHP + PHP 8.3 + Laravel 12)
# ==============================================================================
FROM dunglas/frankenphp:1-php8.3-alpine

# Install system utilities & PHP extensions required by Laravel, MySQL & SQLite
RUN apk add --no-cache \
    bash \
    curl \
    git \
    unzip \
    && install-php-extensions \
    bcmath \
    intl \
    mbstring \
    opcache \
    pcntl \
    pdo_mysql \
    pdo_sqlite \
    zip

# Copy Composer from official image
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Copy composer files first to leverage Docker layer cache
COPY composer.json composer.lock ./

RUN composer install --no-interaction --prefer-dist --optimize-autoloader --no-scripts

# Copy application source
COPY . .

# Discover Laravel packages during image build
RUN php artisan package:discover --ansi

# Ensure storage & cache directories exist and are writable
RUN mkdir -p storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# Production OPcache tuning (no filesystem stat() on every request + JIT enabled)
RUN printf '%s\n' \
    'opcache.enable=1' \
    'opcache.enable_cli=0' \
    'opcache.memory_consumption=128' \
    'opcache.interned_strings_buffer=16' \
    'opcache.max_accelerated_files=20000' \
    'opcache.validate_timestamps=0' \
    'opcache.jit=tracing' \
    'opcache.jit_buffer_size=64M' \
    > /usr/local/etc/php/conf.d/zz-opcache-prod.ini

ENV APP_ENV=production \
    SERVER_NAME=:8000 \
    PORT=8000

EXPOSE 8000

HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 \
    CMD curl -fsS "http://127.0.0.1:${PORT:-8000}/up" || exit 1

CMD ["sh", "-c", "php artisan optimize && exec php artisan octane:frankenphp --host=0.0.0.0 --port=${PORT:-8000} --admin-port=2019 --workers=auto --max-requests=500"]

