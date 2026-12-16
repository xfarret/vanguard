#!/bin/sh
# Prépare Garage (destination S3 de test) au premier démarrage : disposition du nœud,
# clé d'accès et bucket. Relançable sans effet si tout existe déjà.
#   sh docker/garage/init.sh
# Identifiants S3 de développement : GK0123456789abcdef01234567 / 0123…cdef (voir plus bas), région « garage ».
set -eu
g() { docker compose exec -T garage /garage "$@"; }

NODE=$(g node id -q | cut -d@ -f1)
if ! g layout show | grep -q "${NODE%"${NODE#????????????????}"}"; then
  g layout assign -z dc1 -c 1G "$NODE"
  g layout apply --version 1
fi
g key info vanguard >/dev/null 2>&1 \
  || g key import --yes -n vanguard GK0123456789abcdef01234567 0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef
g bucket info vanguard-backups >/dev/null 2>&1 || g bucket create vanguard-backups
g bucket allow --read --write --owner vanguard-backups --key vanguard
