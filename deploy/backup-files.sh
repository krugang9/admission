#!/bin/sh
# Offline backup: stop HTTP writes and PDF workers first. Run DB backup separately.
set -eu
umask 077
root=${1:?absolute application root required}
out=${2:?absolute external backup directory required}
[ -d "$root/storage" ] || exit 1
mkdir -p "$out"
root=$(realpath "$root"); out=$(realpath "$out")
case "$out/" in "$root/"*) echo 'Destination must be outside application tree' >&2; exit 1;; esac
name="knw-files-$(date -u +%Y%m%dT%H%M%SZ).tar.gz"
tar -C "$root" --exclude=storage/tmp --exclude=storage/backups -czf "$out/$name" storage resources
(cd "$out" && sha256sum "$name" > "$name.sha256")
echo "File snapshot created: $name (not a database dump)"
