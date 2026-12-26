#!/usr/bin/env bash
set -euo pipefail

# Respaldo cifrado AES-256 de la base de datos y de los archivos clínicos (consentimientos, XML FEV, RIPS, acuses y adjuntos).
# Los archivos están cifrados con APP_KEY: guarde APP_KEY aparte, porque sin ella el respaldo no se puede leer.
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=docker/scripts/backup-lib.sh
. "${SCRIPT_DIR}/backup-lib.sh"
load_backup_env

BACKUP_DIR="${BACKUP_DIR:-/home/deploy/backups/clinica}"
RETENTION_DAYS="${RETENTION_DAYS:-35}"
ALLOW_UNENCRYPTED="${ALLOW_UNENCRYPTED:-false}"
TIMESTAMP="$(date +%Y%m%d-%H%M%S)"

if [ -n "${BACKUP_ENCRYPTION_PASSPHRASE:-}" ]; then
    SUFFIX="gz.enc"
elif [ "${ALLOW_UNENCRYPTED}" = "true" ]; then
    SUFFIX="gz"
else
    require_passphrase
fi

umask 077
mkdir -p "${BACKUP_DIR}"
chmod 700 "${BACKUP_DIR}"

exec 9> "${BACKUP_DIR}/.backup.lock"
if ! flock -n 9; then
    echo "ABORTADO: ya hay un respaldo en curso." >&2
    exit 1
fi

DB_FILE="${BACKUP_DIR}/clinica-${TIMESTAMP}.sql.${SUFFIX}"
FILES_FILE="${BACKUP_DIR}/clinica-${TIMESTAMP}.files.tar.${SUFFIX}"
trap 'rm -f "${DB_FILE}.partial" "${FILES_FILE}.partial"' EXIT

protect() {
    if [ "${SUFFIX}" = "gz.enc" ]; then
        gzip -9 | encrypt_stream
    else
        gzip -9
    fi
}

publish() {
    mv "$1.partial" "$1"
    (cd "${BACKUP_DIR}" && sha256sum "$(basename "$1")" > "$(basename "$1").sha256")
}

# La base va primero: así todo archivo citado en ella ya existe cuando se copian los archivos.
compose exec -T db sh -c \
    'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqldump --single-transaction --routines --triggers --no-tablespaces -u root "$MYSQL_DATABASE"' \
    < /dev/null | protect > "${DB_FILE}.partial"
publish "${DB_FILE}"

# tar devuelve 1 si un archivo cambia mientras lo lee; ese caso no invalida la copia.
storage_run 'tar -C /var/www/html/storage/app -cf - . || [ $? -eq 1 ]' \
    < /dev/null | protect > "${FILES_FILE}.partial"
publish "${FILES_FILE}"

if ! check_database_backup "${DB_FILE}" || ! check_files_backup "${FILES_FILE}"; then
    echo "ERROR: el respaldo ${TIMESTAMP} quedó incompleto. No se eliminó ningún respaldo anterior." >&2
    exit 1
fi

# Solo se depuran respaldos vencidos después de comprobar el nuevo.
find "${BACKUP_DIR}" -maxdepth 1 -type f \
    \( -name 'clinica-*.gz' -o -name 'clinica-*.gz.enc' -o -name 'clinica-*.sha256' \) \
    -mtime +"${RETENTION_DAYS}" -delete

echo "Respaldo generado y comprobado:"
echo "  Base de datos: ${DB_FILE}"
echo "  Archivos:      ${FILES_FILE}"
