#!/usr/bin/env bash
set -euo pipefail

# Respaldo cifrado AES-256 sin escribir dumps en texto plano en disco cuando se define BACKUP_ENCRYPTION_PASSPHRASE.
COMPOSE_FILE="${COMPOSE_FILE:-docker-compose.prod.yml}"
BACKUP_DIR="${BACKUP_DIR:-/home/deploy/backups/clinica}"
RETENTION_DAYS="${RETENTION_DAYS:-35}"
ALLOW_UNENCRYPTED="${ALLOW_UNENCRYPTED:-false}"
TIMESTAMP="$(date +%Y%m%d-%H%M%S)"

mkdir -p "${BACKUP_DIR}"
chmod 700 "${BACKUP_DIR}"

if [ -n "${BACKUP_ENCRYPTION_PASSPHRASE:-}" ]; then
    OUT_FILE="${BACKUP_DIR}/clinica-${TIMESTAMP}.sql.gz.enc"
    docker compose -f "${COMPOSE_FILE}" exec -T db sh -c \
        'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqldump --single-transaction --routines --triggers --no-tablespaces -u root "$MYSQL_DATABASE"' \
        | gzip -9 \
        | openssl enc -aes-256-cbc -pbkdf2 -iter 100000 -salt -pass env:BACKUP_ENCRYPTION_PASSPHRASE -out "${OUT_FILE}"
    chmod 600 "${OUT_FILE}"
elif [ "${ALLOW_UNENCRYPTED}" = "true" ]; then
    OUT_FILE="${BACKUP_DIR}/clinica-${TIMESTAMP}.sql.gz"
    docker compose -f "${COMPOSE_FILE}" exec -T db sh -c \
        'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqldump --single-transaction --routines --triggers --no-tablespaces -u root "$MYSQL_DATABASE"' \
        | gzip -9 > "${OUT_FILE}"
    chmod 600 "${OUT_FILE}"
else
    echo "ABORTADO: defina BACKUP_ENCRYPTION_PASSPHRASE para cifrar respaldos clínicos (Res. 839/2017)." >&2
    exit 1
fi

find "${BACKUP_DIR}" -type f \( -name 'clinica-*.sql.gz' -o -name 'clinica-*.sql.gz.enc' \) -mtime +"${RETENTION_DAYS}" -delete

echo "Respaldo generado correctamente en: ${OUT_FILE}"
