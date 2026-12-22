#!/usr/bin/env bash
set -euo pipefail

if [ "$#" -lt 1 ]; then
    echo "Uso: $0 <ruta-al-respaldo.sql.gz|.sql.gz.enc> [--yes]" >&2
    exit 1
fi

BACKUP_FILE="$1"
CONFIRM="${2:-}"
COMPOSE_FILE="${COMPOSE_FILE:-docker-compose.prod.yml}"

if [ ! -f "${BACKUP_FILE}" ]; then
    echo "Archivo no encontrado: ${BACKUP_FILE}" >&2
    exit 1
fi

if [ "${CONFIRM}" != "--yes" ]; then
    echo "ABORTADO: confirme explícitamente la sobrescritura de la base de datos pasando --yes." >&2
    exit 1
fi

if [[ "${BACKUP_FILE}" == *.enc ]]; then
    if [ -z "${BACKUP_ENCRYPTION_PASSPHRASE:-}" ]; then
        echo "Defina BACKUP_ENCRYPTION_PASSPHRASE para descifrar el respaldo." >&2
        exit 1
    fi
    openssl enc -d -aes-256-cbc -pbkdf2 -iter 100000 \
        -in "${BACKUP_FILE}" \
        -pass env:BACKUP_ENCRYPTION_PASSPHRASE \
        | gunzip -c \
        | docker compose -f "${COMPOSE_FILE}" exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -u root "$MYSQL_DATABASE"'
else
    gunzip -c "${BACKUP_FILE}" \
        | docker compose -f "${COMPOSE_FILE}" exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -u root "$MYSQL_DATABASE"'
fi

echo "Restauración completada desde ${BACKUP_FILE}"
