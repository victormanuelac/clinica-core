#!/usr/bin/env bash
set -euo pipefail

COMPOSE_FILE="docker-compose.test.yml"
PROJECT_NAME="clinica-test"

if [ ! -f .env ]; then
    echo "Falta archivo .env en el host de staging/test." >&2
    exit 1
fi

if grep -Eq '^APP_ENV=(")?production(")?' .env; then
    echo "ABORTADO: deploy-staging.sh nunca debe ejecutarse con APP_ENV=production." >&2
    exit 1
fi

TLS_DIR="$(grep -E '^TLS_CERTS_DIR=' .env | head -n1 | cut -d'=' -f2- || true)"
TLS_DIR="${TLS_DIR:-./docker/nginx/certs}"
if [ ! -f "${TLS_DIR}/origin.crt" ] || [ ! -f "${TLS_DIR}/origin.key" ]; then
    echo "Faltan certificados TLS (${TLS_DIR}/origin.crt y origin.key) para levantar nginx en staging." >&2
    exit 1
fi

docker compose -f "${COMPOSE_FILE}" -p "${PROJECT_NAME}" build --pull app horizon nginx
docker compose -f "${COMPOSE_FILE}" -p "${PROJECT_NAME}" up -d

docker compose -f "${COMPOSE_FILE}" -p "${PROJECT_NAME}" exec -T -u appuser app php artisan migrate:fresh --seed --force
docker compose -f "${COMPOSE_FILE}" -p "${PROJECT_NAME}" exec -T -u appuser app php artisan optimize:clear
docker compose -f "${COMPOSE_FILE}" -p "${PROJECT_NAME}" exec -T -u appuser app php artisan horizon:terminate || true

echo "Despliegue QA/staging completado."
