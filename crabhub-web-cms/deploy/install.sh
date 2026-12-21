#!/bin/sh
# Deploy pertama di VPS Ubuntu 22.04/24.04 sebagai root, HTTP di port 80. Aman diulang (.env.prod yang sudah ada dipakai lagi).
#   sh deploy/install.sh <domain atau IP server>
set -eu
HOST=${1:?pakai: sh deploy/install.sh <domain atau IP server>}
cd "$(dirname "$0")/.."
DC="docker compose -f docker-compose.prod.yml --env-file .env.prod"

echo "== Paket: Docker, firewall"
apt-get update -q
apt-get install -y -q docker.io docker-compose-v2 ufw openssl
ufw allow OpenSSH && ufw allow 80/tcp && ufw --force enable

echo "== .env.prod"
if [ -f .env.prod ]; then
  echo ".env.prod sudah ada, dipakai apa adanya."
else
  # Kunci yang sudah ada di .env.example diganti (dotenv CI4 memakai nilai pertama, jadi jangan dobel).
  sed -e "s|^CI_ENVIRONMENT = .*|CI_ENVIRONMENT = production|" \
      -e "s|^app.baseURL = .*|app.baseURL = 'http://$HOST/'|" \
      -e "s|^POSTGRES_PASSWORD=.*|POSTGRES_PASSWORD=$(openssl rand -hex 24)|" \
      -e "s|^CRAB_APP_DB_PASSWORD=.*|CRAB_APP_DB_PASSWORD=$(openssl rand -hex 24)|" \
      -e "s|^encryption.key =.*|encryption.key = hex2bin:$(openssl rand -hex 32)|" \
      .env.example > .env.prod
  cat >> .env.prod <<EOF

# --- Produksi VPS (dibuat deploy/install.sh) ---
app.CSPEnabled = true
HTTP_PUBLISH=80
EOF
  chmod 600 .env.prod
  echo ".env.prod dibuat dengan password DB & encryption.key acak."
fi

echo "== Build & jalankan"
$DC up -d --build
$DC ps

echo
echo "Selesai. Cek: curl -fsS http://$HOST/health"
echo "Deploy pertama? Buat tambak & owner:"
echo "  $DC exec -u www-data app php spark crab:init-tambak --company \"PT Nama\" --site \"Nama Tambak\" --location \"Kota\" --owner \"Nama Owner\" --email owner@contoh.com"
