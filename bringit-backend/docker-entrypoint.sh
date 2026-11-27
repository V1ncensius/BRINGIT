#!/bin/sh
# Start Apache on the port the platform assigns (Railway/Render set $PORT; Docker Compose uses 80).
set -e
PORT="${PORT:-80}"
sed -ri "s/^Listen [0-9]+/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# On single-service platforms (Railway) apply the base schema + migrations before serving.
if [ "${RUN_MIGRATIONS_ON_START:-0}" = "1" ]; then
    php /var/www/html/bin/migrate.php
fi

exec "$@"
