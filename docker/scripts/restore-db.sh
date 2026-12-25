#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=docker/scripts/backup-lib.sh
. "${SCRIPT_DIR}/backup-lib.sh"

usage() {
    echo "Uso: $0 <clinica-FECHA.sql.gz[.enc]> [--files <clinica-FECHA.files.tar.gz[.enc]>] --yes" >&2
    exit 1
}

DB_BACKUP=""
FILES_BACKUP=""
CONFIRMED="false"

while [ "$#" -gt 0 ]; do
    case "$1" in
        --yes) CONFIRMED="true" ;;
        --files)
            [ "$#" -ge 2 ] || usage
            FILES_BACKUP="$2"
            shift
            ;;
        -*) usage ;;
        *)
            [ -z "${DB_BACKUP}" ] || usage
            DB_BACKUP="$1"
            ;;
    esac
    shift
done

[ -n "${DB_BACKUP}" ] || usage

for file in "${DB_BACKUP}" ${FILES_BACKUP:+"${FILES_BACKUP}"}; do
    if [ ! -f "${file}" ]; then
        echo "Archivo no encontrado: ${file}" >&2
        exit 1
    fi
done

if [ "${CONFIRMED}" != "true" ]; then
    echo "ABORTADO: confirme explícitamente la sobrescritura de la base de datos pasando --yes." >&2
    exit 1
fi

load_backup_env
if [[ "${DB_BACKUP}${FILES_BACKUP}" == *.enc* ]]; then
    require_passphrase
fi

# Todo se comprueba antes de tocar datos: una copia dañada no deja la base a medio restaurar.
if ! check_database_backup "${DB_BACKUP}"; then
    echo "ABORTADO: el respaldo de base de datos está dañado, incompleto o la frase de cifrado no corresponde." >&2
    exit 1
fi

if [ -n "${FILES_BACKUP}" ] && ! check_files_backup "${FILES_BACKUP}"; then
    echo "ABORTADO: el respaldo de archivos está dañado, incompleto o la frase de cifrado no corresponde." >&2
    exit 1
fi

open_backup "${DB_BACKUP}" \
    | compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -u root "$MYSQL_DATABASE"'
echo "Base de datos restaurada desde ${DB_BACKUP}"

if [ -n "${FILES_BACKUP}" ]; then
    # Agrega o reemplaza archivos; nunca borra los que ya existen.
    open_backup "${FILES_BACKUP}" | storage_run 'tar -C /var/www/html/storage/app --no-overwrite-dir -xf -'
    echo "Archivos clínicos restaurados desde ${FILES_BACKUP}"
else
    echo "AVISO: no se restauraron archivos clínicos (use --files)." >&2
fi
