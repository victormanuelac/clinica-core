#!/usr/bin/env bash
# Funciones compartidas por backup-db.sh, restore-db.sh y verify-backup.sh. No se ejecuta directamente.

COMPOSE_FILE="${COMPOSE_FILE:-docker-compose.prod.yml}"
BACKUP_ENV_FILE="${BACKUP_ENV_FILE:-${HOME}/.config/clinica/backup.env}"

# La frase de cifrado puede venir del entorno o de un archivo legible solo por su dueño.
load_backup_env() {
    if [ -n "${BACKUP_ENCRYPTION_PASSPHRASE:-}" ] || [ ! -f "${BACKUP_ENV_FILE}" ]; then
        return 0
    fi

    if [ -n "$(find "${BACKUP_ENV_FILE}" -maxdepth 0 -perm /077)" ]; then
        echo "ABORTADO: ${BACKUP_ENV_FILE} debe tener permisos 600." >&2
        exit 1
    fi

    set -a
    # shellcheck disable=SC1090
    . "${BACKUP_ENV_FILE}"
    set +a
}

require_passphrase() {
    if [ -z "${BACKUP_ENCRYPTION_PASSPHRASE:-}" ]; then
        echo "ABORTADO: defina BACKUP_ENCRYPTION_PASSPHRASE (entorno o ${BACKUP_ENV_FILE})." >&2
        exit 1
    fi
}

compose() {
    docker compose -f "${COMPOSE_FILE}" "$@"
}

# Contenedor efímero de `app` con el volumen de archivos clínicos: no exige que la aplicación esté en marcha.
storage_run() {
    compose run --rm --no-deps -T -u appuser --entrypoint sh app -c "$1"
}

encrypt_stream() {
    openssl enc -aes-256-cbc -pbkdf2 -iter 100000 -salt -pass env:BACKUP_ENCRYPTION_PASSPHRASE
}

# Escribe en stdout el contenido descifrado y descomprimido de un respaldo.
open_backup() {
    if [[ "$1" == *.enc ]]; then
        openssl enc -d -aes-256-cbc -pbkdf2 -iter 100000 -in "$1" -pass env:BACKUP_ENCRYPTION_PASSPHRASE | gunzip -c
    else
        gunzip -c "$1"
    fi
}

check_sha256() {
    if [ ! -f "$1.sha256" ]; then
        echo "AVISO: $1 no tiene archivo .sha256; se comprueba solo su lectura completa." >&2
        return 0
    fi

    (cd "$(dirname "$1")" && sha256sum --check --quiet "$(basename "$1").sha256")
}

# Un volcado truncado se puede descifrar sin error: la última línea confirma que terminó.
check_database_backup() {
    check_sha256 "$1" && open_backup "$1" | tail -n 1 | grep -q '^-- Dump completed'
}

check_files_backup() {
    check_sha256 "$1" && open_backup "$1" | tar -tf - > /dev/null
}
