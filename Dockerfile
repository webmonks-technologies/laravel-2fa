# Laravel 2FA v1.2 Enterprise Multi-Stage Docker Build
# Production-ready container with security hardening

# Build stage
FROM php:8.2-fpm-alpine AS builder

LABEL maintainer="WebMonks Technologies <support@webmonks.in>"
LABEL version="1.2.0"
LABEL description="Laravel 2FA Enterprise - Production Container"

# Install build dependencies and PHP extensions
RUN apk add --no-cache --virtual .build-deps \
    $PHPIZE_DEPS \
    curl-dev \
    imagemagick-dev \
    libtool \
    libxml2-dev \
    postgresql-dev \
    sqlite-dev \
    openldap-dev \
    libzip-dev \
    freetype-dev \
    libjpeg-turbo-dev \
    libpng-dev \
    icu-dev \
    oniguruma-dev \
    && apk add --no-cache \
    curl \
    git \
    imagemagick \
    mysql-client \
    postgresql-client \
    libpng \
    libjpeg-turbo \
    freetype \
    icu \
    libzip \
    oniguruma \
    openldap \
    libxml2 \
    sqlite

# Configure and install PHP extensions
RUN docker-php-ext-configure gd \
    --with-freetype \
    --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
    bcmath \
    curl \
    ctype \
    dom \
    fileinfo \
    gd \
    intl \
    json \
    ldap \
    mbstring \
    openssl \
    pdo \
    pdo_mysql \
    pdo_pgsql \
    pdo_sqlite \
    pcntl \
    session \
    tokenizer \
    xml \
    xmlwriter \
    zip

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Copy composer files
COPY composer.json composer.lock ./

# Install dependencies
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --optimize-autoloader

# Copy source code
COPY . .

# Generate autoloader and run post-install scripts
RUN composer dump-autoload --optimize \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 755 storage bootstrap/cache

# Production stage
FROM php:8.2-fpm-alpine AS production

# Create non-root user
RUN addgroup -g 1001 laravel2fa \
    && adduser -D -s /bin/sh -u 1001 -G laravel2fa laravel2fa

# Install production dependencies
RUN apk add --no-cache \
    nginx \
    supervisor \
    curl \
    imagemagick \
    mysql-client \
    postgresql-client \
    libpng \
    libjpeg-turbo \
    freetype \
    icu \
    libzip \
    oniguruma \
    openldap \
    libxml2 \
    sqlite \
    redis \
    && rm -rf /var/cache/apk/*

# Copy PHP extensions from builder
COPY --from=builder /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=builder /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/

# Copy application from builder
COPY --from=builder --chown=laravel2fa:laravel2fa /var/www/html /var/www/html

# Copy configuration files
COPY deployment/docker/php/php.ini /usr/local/etc/php/php.ini
COPY deployment/docker/php/php-fpm.conf /usr/local/etc/php-fpm.conf
COPY deployment/docker/nginx/nginx.conf /etc/nginx/nginx.conf
COPY deployment/docker/nginx/default.conf /etc/nginx/http.d/default.conf
COPY deployment/docker/supervisor/supervisord.conf /etc/supervisor/conf.d/supervisord.conf

# Create required directories
RUN mkdir -p \
    /var/log/nginx \
    /var/log/supervisor \
    /var/run/supervisor \
    /run/nginx \
    && chown -R laravel2fa:laravel2fa \
    /var/www/html \
    /var/log/nginx \
    /var/log/supervisor \
    /var/run/supervisor \
    /run/nginx

# Set working directory
WORKDIR /var/www/html

# Health check
HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 \
    CMD curl -f http://localhost/health || exit 1

# Expose port
EXPOSE 80

# Switch to non-root user
USER laravel2fa

# Start supervisor
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]

# Development stage
FROM builder AS development

# Install development tools
RUN apk add --no-cache \
    nodejs \
    npm \
    bash \
    vim \
    && composer install --dev

# Install Xdebug
RUN pecl install xdebug \
    && docker-php-ext-enable xdebug

# Copy development configuration
COPY deployment/docker/php/php-dev.ini /usr/local/etc/php/php.ini
COPY deployment/docker/php/xdebug.ini /usr/local/etc/php/conf.d/xdebug.ini

# Expose additional ports for development
EXPOSE 80 9000 9003

# Development command
CMD ["php-fpm"]