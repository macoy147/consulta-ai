FROM php:8.4-apache

# Install system dependencies and PHP extensions required by Laravel and CONSULTA.AI
RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        unzip \
        ca-certificates \
        libzip-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        libwebp-dev \
        libonig-dev \
        libxml2-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql \
        zip \
        gd \
        mbstring \
        bcmath \
        opcache \
        exif \
    && rm -rf /var/lib/apt/lists/*

# Install Composer from the official image
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Enable Apache modules and serve Laravel from /var/www/html/public
RUN a2enmod rewrite headers \
    && printf '%s\n' \
        'ServerName localhost' \
        > /etc/apache2/conf-available/servername.conf \
    && a2enconf servername \
    && printf '%s\n' \
        '<VirtualHost *:10000>' \
        '    DocumentRoot /var/www/html/public' \
        '    <Directory /var/www/html/public>' \
        '        AllowOverride All' \
        '        Require all granted' \
        '    </Directory>' \
        '    ErrorLog ${APACHE_LOG_DIR}/error.log' \
        '    CustomLog ${APACHE_LOG_DIR}/access.log combined' \
        '</VirtualHost>' \
        > /etc/apache2/sites-available/000-default.conf \
    && sed -ri 's/Listen 80/Listen 10000/g' /etc/apache2/ports.conf

# Configure PHP limits and OPcache for Render free-tier container
RUN printf '%s\n' \
        'upload_max_filesize = 10M' \
        'post_max_size = 12M' \
        'max_execution_time = 120' \
        'memory_limit = 256M' \
        'upload_tmp_dir = /var/www/html/storage/app/private/php-uploads' \
        'opcache.enable = 1' \
        'opcache.validate_timestamps = 0' \
        > /usr/local/etc/php/conf.d/consulta.ini

WORKDIR /var/www/html

# Install production PHP dependencies first for better Docker layer caching
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-interaction --no-scripts --optimize-autoloader

# Copy application source (secrets/local files excluded via .dockerignore)
COPY . .

# Remove any stray cached files and prepare writable runtime directories
RUN rm -f bootstrap/cache/*.php \
    && mkdir -p \
        storage/app/private/php-uploads \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && php artisan package:discover --ansi --no-interaction \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

# Install startup script with LF line endings
COPY tools/render-start.sh /usr/local/bin/render-start.sh
RUN sed -i 's/\r$//' /usr/local/bin/render-start.sh \
    && chmod +x /usr/local/bin/render-start.sh

EXPOSE 10000

CMD ["/usr/local/bin/render-start.sh"]
