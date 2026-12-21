#!/bin/sh
# Deploy pertama di VPS Ubuntu 22.04/24.04 sebagai root, HTTPS lewat Cloudflare Tunnel (tidak ada port web yang dibuka).
# Aman diulang (.env.prod yang sudah ada dipakai lagi). Token tunnel ditanyakan tanpa tampil di layar.
#   sh deploy/install.sh crabhub.domainanda.com
set -eu
DOMAIN=${1:?pakai: sh deploy/install.sh <domain di Cloudflare>}
cd "$(dirname "$0")/.."
DC="docker compose -f docker-compose.prod.yml --env-file .env.prod --profile tunnel"

echo "== Paket: Docker, firewall"
apt-get update -q
apt-get install -y -q docker.io docker-compose-v2 ufw openssl
ufw allow OpenSSH && ufw --force enable # web masuk lewat tunnel keluar, bukan port masuk

echo "== .env.prod"
if [ -f .env.prod ]; then
  echo ".env.prod sudah ada, dipakai apa adanya."
else
  printf "Tempel token Cloudflare Tunnel (tidak tampil), lalu Enter: "
  stty -echo 2>/dev/null || true; read -r TOKEN; stty echo 2>/dev/null || true; echo
  [ -n "$TOKEN" ] || { echo "Token kosong."; exit 1; }
  # Kunci yang sudah ada di .env.example diganti (dotenv CI4 memakai nilai pertama, jadi jangan dobel).
  sed -e "s|^CI_ENVIRONMENT = .*|CI_ENVIRONMENT = production|" \
      -e "s|^app.baseURL = .*|app.baseURL = 'https://$DOMAIN/'|" \
      -e "s|^POSTGRES_PASSWORD=.*|POSTGRES_PASSWORD=$(openssl rand -hex 24)|" \
      -e "s|^CRAB_APP_DB_PASSWORD=.*|CRAB_APP_DB_PASSWORD=$(openssl rand -hex 24)|" \
      -e "s|^encryption.key =.*|encryption.key = hex2bin:$(openssl rand -hex 32)|" \
      .env.example > .env.prod
  cat >> .env.prod <<EOF

# --- Produksi VPS (dibuat deploy/install.sh) ---
app.CSPEnabled = true
cookie.secure = true
HTTP_PUBLISH=127.0.0.1:8080
CLOUDFLARE_TUNNEL_TOKEN=$TOKEN
EOF
  chmod 600 .env.prod
  echo ".env.prod dibuat dengan password DB & encryption.key acak."
fi

echo "== Build & jalankan"
$DC up -d --build
$DC ps

echo
echo "Selesai. Cek di server: curl -fsS http://127.0.0.1:8080/health"
echo "Lalu dari browser: https://$DOMAIN (Public Hostname tunnel harus mengarah ke http://app:80)"
echo "Deploy pertama? Buat tambak & owner:"
echo "  $DC exec -u www-data app php spark crab:init-tambak --company \"PT Nama\" --site \"Nama Tambak\" --location \"Kota\" --owner \"Nama Owner\" --email owner@contoh.com"
