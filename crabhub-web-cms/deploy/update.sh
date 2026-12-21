#!/bin/sh
# Update ke versi terbaru master: tarik kode, build ulang, migrasi jalan otomatis (service migrate). Data & foto tetap.
#   sh deploy/update.sh
set -eu
cd "$(dirname "$0")/.."
DC="docker compose -f docker-compose.prod.yml --env-file .env.prod --profile tunnel"
git pull --ff-only
$DC up -d --build
docker image prune -f
$DC ps
