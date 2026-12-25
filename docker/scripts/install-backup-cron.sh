#!/usr/bin/env bash
set -euo pipefail

# Programa en el crontab del usuario actual el respaldo diario y la prueba semanal de restauración. Se puede repetir sin duplicar.
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(cd "${SCRIPT_DIR}/../.." && pwd)"
# shellcheck source=docker/scripts/backup-lib.sh
. "${SCRIPT_DIR}/backup-lib.sh"

MARKER="# clinica-core:backup"
LOG_FILE="${BACKUP_LOG_FILE:-${HOME}/clinica-backup.log}"

if [ ! -f "${BACKUP_ENV_FILE}" ]; then
    cat >&2 <<MSG
ABORTADO: falta ${BACKUP_ENV_FILE}. Créelo con permisos 600 y este contenido:
  BACKUP_ENCRYPTION_PASSPHRASE='<frase larga, guardada también fuera del servidor>'
  BACKUP_DIR='/home/deploy/backups/clinica'
MSG
    exit 1
fi

unset BACKUP_ENCRYPTION_PASSPHRASE
load_backup_env
require_passphrase

ENTRIES="$(printf '%s\n' \
    "30 1 * * * cd '${PROJECT_DIR}' && BACKUP_ENV_FILE='${BACKUP_ENV_FILE}' bash docker/scripts/backup-db.sh >> '${LOG_FILE}' 2>&1 ${MARKER}" \
    "30 4 * * 0 cd '${PROJECT_DIR}' && BACKUP_ENV_FILE='${BACKUP_ENV_FILE}' bash docker/scripts/verify-backup.sh >> '${LOG_FILE}' 2>&1 ${MARKER}")"

{ crontab -l 2> /dev/null | grep -vF "${MARKER}" || true; echo "${ENTRIES}"; } | crontab -

echo "Respaldo diario (01:30) y prueba de restauración semanal (domingo 04:30) programados. Registro: ${LOG_FILE}"
