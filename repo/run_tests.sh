#!/usr/bin/env bash
# Build the docker stack and run the full HTTP test suite end-to-end against real MySQL.
# No mocks. No host PHP. Secrets are NOT committed: this script generates a local,
# gitignored `.env` with ephemeral keys (and `docker compose` interpolates them).
set -euo pipefail

cd "$(dirname "$0")"

ensure_secret() {
  # Generate a base64-encoded 32-byte random key.
  python3 -c "import os, base64; print('base64:'+base64.b64encode(os.urandom(32)).decode())" 2>/dev/null \
    || head -c 32 /dev/urandom | base64 | sed 's/^/base64:/'
}

if [ ! -f .env ] || ! grep -q '^APP_KEY=base64:' .env 2>/dev/null; then
  echo "[run_tests] generating ephemeral secrets into .env (gitignored)"
  cat > .env <<EOF
APP_KEY=$(ensure_secret)
LOG_MASK_KEY=$(ensure_secret)
SERVICE_ACCOUNT_CREDENTIAL_KEY=$(ensure_secret)
APP_ENV=production
APP_DEBUG=false
DB_DATABASE=meridian
DB_USERNAME=meridian
DB_PASSWORD=meridian_local
EOF
fi

# docker compose reads ./.env automatically for variable interpolation.

echo "[run_tests] stopping previous containers (preserving volumes)"
docker compose down --remove-orphans >/dev/null 2>&1 || true

echo "[run_tests] building app image"
docker compose build app

echo "[run_tests] starting MySQL"
docker compose up -d mysql

echo "[run_tests] waiting for MySQL to become healthy"
for i in $(seq 1 60); do
  status=$(docker inspect --format='{{.State.Health.Status}}' meridian_mysql 2>/dev/null || echo "starting")
  if [ "$status" = "healthy" ]; then
    echo "[run_tests] MySQL healthy"
    break
  fi
  sleep 2
done
if [ "$status" != "healthy" ]; then
  echo "[run_tests] MySQL never became healthy" >&2
  docker compose logs mysql | tail -50
  exit 1
fi

echo "[run_tests] verifying both DBs exist (created by mysql init.sql)"
docker compose exec -T mysql mysql -umeridian -pmeridian_local -e "SHOW DATABASES;" 2>&1 | grep -E "^meridian" || true

echo "[run_tests] installing composer deps + running migrations (fresh schema)"
docker compose run --rm \
  -e COMPOSER_PROCESS_TIMEOUT=0 \
  app php artisan migrate:fresh --force

echo "[run_tests] running test suite"
set +e
docker compose run --rm \
  -e RUN_MIGRATIONS=0 \
  -e APP_ENV=testing \
  -e DB_DATABASE=meridian_test \
  -e CACHE_STORE=array \
  -e SESSION_DRIVER=array \
  -e QUEUE_CONNECTION=sync \
  -e LOG_CHANNEL=null \
  app php artisan test --colors=never
EXIT=$?
set -e

echo "[run_tests] exit=$EXIT"
exit $EXIT
