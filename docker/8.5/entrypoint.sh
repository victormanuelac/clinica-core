#!/usr/bin/env bash
set -euo pipefail

# Evitar que credenciales administrativas de BD lleguen al entorno PHP/Horizon
unset MYSQL_ROOT_PASSWORD DB_ROOT_PASSWORD

mkdir -p \
    /var/www/html/storage/app/private \
    /var/www/html/storage/app/public \
    /var/www/html/storage/framework/cache \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache

if [ "${1:-}" = "horizon" ]; then
    exec php /var/www/html/artisan horizon
fi

exec "$@"
