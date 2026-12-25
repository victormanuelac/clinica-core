#!/usr/bin/env bash
set -euo pipefail

# Prueba real de restauración: carga el respaldo en un MySQL desechable, sin red ni volúmenes, y confirma
# que cada archivo citado en la base está en el respaldo de archivos. No toca los datos de producción.
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=docker/scripts/backup-lib.sh
. "${SCRIPT_DIR}/backup-lib.sh"
load_backup_env

BACKUP_DIR="${BACKUP_DIR:-/home/deploy/backups/clinica}"
DB_BACKUP="${1:-$(find "${BACKUP_DIR}" -maxdepth 1 -name 'clinica-*.sql.gz*' ! -name '*.sha256' | sort | tail -n 1)}"

if [ -z "${DB_BACKUP}" ] || [ ! -f "${DB_BACKUP}" ]; then
    echo "No hay respaldo para verificar en ${BACKUP_DIR}." >&2
    exit 1
fi

FILES_BACKUP="${2:-${DB_BACKUP/.sql.gz/.files.tar.gz}}"

if [ ! -f "${FILES_BACKUP}" ]; then
    echo "ERROR: falta el respaldo de archivos ${FILES_BACKUP}." >&2
    exit 1
fi

if [[ "${DB_BACKUP}" == *.enc ]]; then
    require_passphrase
fi

check_database_backup "${DB_BACKUP}" || { echo "ERROR: respaldo de base de datos dañado o incompleto." >&2; exit 1; }
check_files_backup "${FILES_BACKUP}" || { echo "ERROR: respaldo de archivos dañado o incompleto." >&2; exit 1; }

umask 077
WORK_DIR="$(mktemp -d)"
CONTAINER="clinica-verify-$$-$(date +%s)"
trap 'docker rm -f -v "${CONTAINER}" > /dev/null 2>&1 || true; rm -rf "${WORK_DIR}"' EXIT

docker run -d --name "${CONTAINER}" --network none --memory 1g \
    -e MYSQL_ALLOW_EMPTY_PASSWORD=yes -e MYSQL_DATABASE=verify mysql:8.4 > /dev/null

query() {
    docker exec -i "${CONTAINER}" mysql -u root --batch --skip-column-names verify "$@"
}

# El arranque inicial usa un servidor temporal sin puerto: solo el definitivo responde por TCP.
for _ in $(seq 1 90); do
    docker exec "${CONTAINER}" mysqladmin ping -h 127.0.0.1 -u root --silent > /dev/null 2>&1 && break
    sleep 1
done

open_backup "${DB_BACKUP}" | query

MIGRATIONS="$(query -e 'SELECT COUNT(*) FROM migrations')"
ENCOUNTERS="$(query -e 'SELECT COUNT(*) FROM clinical_encounters')"
TRIGGERS="$(query -e "SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = 'verify'")"

if [ "${MIGRATIONS}" -eq 0 ] || [ "${TRIGGERS}" -eq 0 ]; then
    echo "ERROR: la base restaurada no tiene migraciones o triggers de inmutabilidad." >&2
    exit 1
fi

query -e "
    SELECT storage_path FROM informed_consents WHERE storage_path IS NOT NULL
    UNION SELECT json_storage_path FROM rips_transmissions WHERE json_storage_path IS NOT NULL
    UNION SELECT cuv_ack_storage_path FROM rips_transmissions WHERE cuv_ack_storage_path IS NOT NULL
    UNION SELECT xml_storage_path FROM health_invoices WHERE xml_storage_path IS NOT NULL
    UNION SELECT storage_path FROM support_ticket_attachments WHERE purged_at IS NULL
" | sort -u > "${WORK_DIR}/expected"
open_backup "${FILES_BACKUP}" | tar -tf - | sed -n 's#^\./private/##p' | sort -u > "${WORK_DIR}/present"
comm -23 "${WORK_DIR}/expected" "${WORK_DIR}/present" > "${WORK_DIR}/missing"

if [ -s "${WORK_DIR}/missing" ]; then
    echo "ERROR: faltan $(wc -l < "${WORK_DIR}/missing") archivo(s) citados en la base:" >&2
    head -n 20 "${WORK_DIR}/missing" >&2
    exit 1
fi

echo "Restauración verificada: ${MIGRATIONS} migraciones, ${ENCOUNTERS} atenciones, ${TRIGGERS} triggers y $(wc -l < "${WORK_DIR}/expected") archivo(s) clínico(s) presentes."
