#!/usr/bin/env bash
set -euo pipefail

COMPOSE_FILE="docker-compose.prod.yml"
PROJECT_NAME="clinica-prod"

if [ ! -f .env ]; then
    echo "Falta archivo .env de producción." >&2
    exit 1
fi

if grep -Eq '^APP_DEBUG=(")?(true|1)(")?' .env; then
    echo "ABORTADO: APP_DEBUG habilitado no está permitido en producción." >&2
    exit 1
fi

if ! grep -Eq '^APP_ENV=(")?production(")?' .env; then
    echo "ABORTADO: APP_ENV debe ser production." >&2
    exit 1
fi

TLS_DIR="$(grep -E '^TLS_CERTS_DIR=' .env | head -n1 | cut -d'=' -f2- || true)"
TLS_DIR="${TLS_DIR:-/opt/clinica/certs}"
if [ ! -f "${TLS_DIR}/origin.crt" ] || [ ! -f "${TLS_DIR}/origin.key" ]; then
    echo "ABORTADO: faltan certificados TLS (${TLS_DIR}/origin.crt y origin.key)." >&2
    exit 1
fi

echo "1/5 Construyendo imágenes productivas (--no-dev + assets compilados)..."
docker compose -f "${COMPOSE_FILE}" -p "${PROJECT_NAME}" build --pull app horizon scheduler nginx

echo "2/5 Asegurando base de datos activa y generando respaldo cifrado previo..."
docker compose -f "${COMPOSE_FILE}" -p "${PROJECT_NAME}" up -d --wait db redis
COMPOSE_FILE="${COMPOSE_FILE}" bash docker/scripts/backup-db.sh

echo "3/5 Aplicando migraciones incrementales (PROHIBIDO migrate:fresh)..."
docker compose -f "${COMPOSE_FILE}" -p "${PROJECT_NAME}" up -d app horizon scheduler nginx
docker compose -f "${COMPOSE_FILE}" -p "${PROJECT_NAME}" exec -T -u appuser app php artisan down --retry=60 || true
trap 'docker compose -f "${COMPOSE_FILE}" -p "${PROJECT_NAME}" exec -T -u appuser app php artisan up || true' EXIT
docker compose -f "${COMPOSE_FILE}" -p "${PROJECT_NAME}" exec -T -u appuser app php artisan migrate --force

echo "4/5 Optimizando caché y recargando Horizon..."
docker compose -f "${COMPOSE_FILE}" -p "${PROJECT_NAME}" exec -T -u appuser app php artisan config:cache
docker compose -f "${COMPOSE_FILE}" -p "${PROJECT_NAME}" exec -T -u appuser app php artisan route:cache
docker compose -f "${COMPOSE_FILE}" -p "${PROJECT_NAME}" exec -T -u appuser app php artisan view:cache
docker compose -f "${COMPOSE_FILE}" -p "${PROJECT_NAME}" exec -T -u appuser app php artisan up
docker compose -f "${COMPOSE_FILE}" -p "${PROJECT_NAME}" exec -T -u appuser app php artisan horizon:terminate || true

echo "5/5 Despliegue productivo completado."

if ! crontab -l 2> /dev/null | grep -qF "# clinica-core:backup"; then
    echo "AVISO: el respaldo diario no está programado. Ejecute: bash docker/scripts/install-backup-cron.sh" >&2
fi
