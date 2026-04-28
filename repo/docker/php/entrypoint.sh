#!/usr/bin/env bash
set -euo pipefail

cd /var/www/html

# Create an empty .env if missing — silences vlucas/phpdotenv warning under tests.
# All real env values are bundled in docker-compose.yml; this file stays empty.
[ -f .env ] || : > .env

# Install composer deps if vendor is missing (bind-mounted host dir).
if [ ! -f vendor/autoload.php ]; then
  echo "[entrypoint] installing composer dependencies"
  composer install --no-interaction --prefer-dist
fi

# Ensure storage + bootstrap dirs exist (fresh clones won't have them).
mkdir -p storage/framework/{cache,sessions,views,testing} \
         storage/logs storage/app/covers storage/app/exports storage/app/backups \
         bootstrap/cache
chmod -R u+rwX storage bootstrap/cache 2>/dev/null || true

# Wait for MySQL via PDO (alpine mariadb-client TLS-mismatches with MySQL 8 server).
if [ -n "${DB_HOST:-}" ]; then
  for i in $(seq 1 60); do
    if php -r "try { new PDO('mysql:host='.getenv('DB_HOST').';port='.getenv('DB_PORT').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); exit(0); } catch (\Throwable \$e) { exit(1); }" 2>/dev/null; then
      break
    fi
    sleep 1
  done
fi

# Run migrations on first boot for the production database.
if [ "${RUN_MIGRATIONS:-1}" = "1" ]; then
  php artisan migrate --force --no-interaction || true
  php artisan db:seed --force --no-interaction 2>/dev/null || true
fi

exec "$@"
