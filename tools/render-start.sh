#!/usr/bin/env bash
set -euo pipefail

PORT="${PORT:-10000}"

# Bind Apache to Render's dynamic PORT
sed -ri "s/Listen [0-9]+/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Ensure writable Laravel runtime and private upload directories exist
mkdir -p \
    /var/www/html/storage/app/private/php-uploads \
    /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache

# Copy mounted SSL CA secret (e.g. /etc/secrets/ca.pem) to a www-data-readable file
if [ -n "${MYSQL_ATTR_SSL_CA:-}" ]; then
    if [ ! -f "${MYSQL_ATTR_SSL_CA}" ] && [ -f "/etc/secrets/$(basename "${MYSQL_ATTR_SSL_CA}")" ]; then
        MYSQL_ATTR_SSL_CA="/etc/secrets/$(basename "${MYSQL_ATTR_SSL_CA}")"
    fi
    if [ -f "${MYSQL_ATTR_SSL_CA}" ]; then
        cp "${MYSQL_ATTR_SSL_CA}" /var/www/html/storage/app/private/runtime-ca.pem
        chown www-data:www-data /var/www/html/storage/app/private/runtime-ca.pem
        chmod 640 /var/www/html/storage/app/private/runtime-ca.pem
        export MYSQL_ATTR_SSL_CA="/var/www/html/storage/app/private/runtime-ca.pem"
    else
        echo "[render-start] WARNING: MYSQL_ATTR_SSL_CA file not found at ${MYSQL_ATTR_SSL_CA}" >&2
    fi
fi

cd /var/www/html

# Rebuild caches using Render's runtime environment variables and Secret Files
php artisan optimize:clear --no-interaction
php artisan config:cache --no-interaction
php artisan route:cache --no-interaction
php artisan view:cache --no-interaction

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --force --no-interaction
fi

# Ensure Apache's www-data user owns all generated cache, log, and runtime files
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R ug+rwX /var/www/html/storage /var/www/html/bootstrap/cache

# Verify MySQL TLS connectivity explicitly as www-data before accepting traffic
su -s /bin/sh www-data -c 'php -r "require \"/var/www/html/vendor/autoload.php\"; \$app = require \"/var/www/html/bootstrap/app.php\"; \$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); Illuminate\Support\Facades\DB::connection()->getPdo(); echo \"[render-start] MySQL connection verified as www-data.\n\";"'

exec apache2-foreground
