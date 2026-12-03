#!/usr/bin/env bash
# Crea un respaldo comprimido, validado y con permisos privados del volumen MySQL.
set -euo pipefail

backup_dir="${BACKUP_DIR:-$PWD/backups}"
timestamp="$(date -u +%Y%m%dT%H%M%SZ)"
backup_file="$backup_dir/oficioclick_$timestamp.sql.gz"
temporary_file="$backup_file.tmp.$$"

mkdir -p "$backup_dir"
chmod 700 "$backup_dir"

if [[ -e "$backup_file" || -e "$temporary_file" ]]; then
    echo "Backup path already exists: $backup_file" >&2
    exit 1
fi

cleanup() {
    # Elimina únicamente el archivo temporal de esta ejecución si el respaldo falla.
    rm -f -- "$temporary_file"
}
trap cleanup EXIT

docker compose exec -T db sh -lc '
    set -eu
    umask 077
    client_config=$(mktemp)
    trap '\''rm -f "$client_config"'\'' EXIT
    printf "[client]\nuser=root\npassword=%s\n" "$MYSQL_ROOT_PASSWORD" > "$client_config"
    mysqldump --defaults-extra-file="$client_config" --single-transaction --routines --triggers --hex-blob --default-character-set=utf8mb4 "$MYSQL_DATABASE"
    ' \
    | gzip -c > "$temporary_file"

gzip -t "$temporary_file"
chmod 600 "$temporary_file"
mv -- "$temporary_file" "$backup_file"
sha256sum "$backup_file"
echo "Backup created: $backup_file"
