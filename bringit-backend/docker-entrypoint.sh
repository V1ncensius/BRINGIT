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

# Optional matchmaking demo data: SEED_DUMMY_TEAMS=1 creates verified dummy teams for every
# city × sport × level (idempotent; existing accounts are skipped). Remove the flag afterwards.
if [ "${SEED_DUMMY_TEAMS:-0}" = "1" ]; then
    php /var/www/html/database/seed_dummy_teams.php || true
fi

# Optional first-admin bootstrap for platforms without shell access: set ADMIN_EMAIL and
# ADMIN_PASSWORD (16+ chars) in the dashboard, deploy once, then remove ADMIN_PASSWORD.
# An existing account is never modified.
if [ -n "${ADMIN_EMAIL:-}" ] && [ -n "${ADMIN_PASSWORD:-}" ]; then
    php /var/www/html/bin/create_admin.php || true
fi

exec "$@"
