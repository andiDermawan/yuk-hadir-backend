#!/usr/bin/env bash
set -euo pipefail

export PORT="${PORT:-10000}"

# Update Apache listening port to match Render's injected $PORT
sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf

WRITABLE_DIR="/var/www/html/writable"
mkdir -p \
    "${WRITABLE_DIR}/cache" \
    "${WRITABLE_DIR}/logs" \
    "${WRITABLE_DIR}/session" \
    "${WRITABLE_DIR}/uploads" \
    "${WRITABLE_DIR}/uploads/leaves"

chown -R www-data:www-data "${WRITABLE_DIR}"
chmod -R 775 "${WRITABLE_DIR}"

# Optional: materialize PEM CA certificate passed as an env variable (for Aiven/managed MySQL)
if [ -n "${DB_SSL_CA_PEM:-}" ]; then
    printf '%b\n' "${DB_SSL_CA_PEM}" > /tmp/mysql-ca.pem
    chmod 644 /tmp/mysql-ca.pem
    export DB_SSL_CA="/tmp/mysql-ca.pem"
fi

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    echo "[entrypoint] Running database migrations..."
    su -s /bin/sh www-data -c "php /var/www/html/spark migrate"
fi

if [ -n "${BOOTSTRAP_ADMIN_IDENTIFIER:-}" ] && [ -n "${BOOTSTRAP_ADMIN_PASSWORD:-}" ]; then
    echo "[entrypoint] Bootstrapping initial admin account (if missing)..."
    su -s /bin/sh www-data -c "php /var/www/html/spark admin:bootstrap"
fi

if [ "${RUN_SEEDER:-}" = "UlmSeeder" ] || [ "${RUN_SEEDER:-}" = "DemoSeeder" ]; then
    echo "[entrypoint] Running database seeder: ${RUN_SEEDER}..."
    su -s /bin/sh www-data -c "php /var/www/html/spark db:seed ${RUN_SEEDER}"
fi

exec "$@"
