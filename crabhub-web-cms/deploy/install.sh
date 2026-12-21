#!/bin/sh
# Deploy pertama di VPS Ubuntu 22.04/24.04 sebagai root. Aman diulang (.env.prod & sertifikat yang sudah ada dipakai lagi).
#   sh deploy/install.sh crabhub.domainanda.com email@anda.com
set -eu
DOMAIN=${1:?pakai: sh deploy/install.sh <domain> <email>}
EMAIL=${2:?pakai: sh deploy/install.sh <domain> <email>}
cd "$(dirname "$0")/.."
DIR=$(pwd)
DC="docker compose -f $DIR/docker-compose.prod.yml --env-file $DIR/.env.prod"

echo "== Paket: Docker, Certbot, firewall"
apt-get update -q
apt-get install -y -q docker.io docker-compose-v2 certbot ufw openssl
ufw allow OpenSSH && ufw allow 80/tcp && ufw allow 443/tcp && ufw --force enable

echo "== .env.prod"
if [ -f .env.prod ]; then
  echo ".env.prod sudah ada, dipakai apa adanya."
else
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
DOMAIN=$DOMAIN
NGINX_MODE=https
HTTP_PUBLISH=80
HTTPS_PUBLISH=443
LETSENCRYPT_DIR=/etc/letsencrypt
EOF
  chmod 600 .env.prod
  echo ".env.prod dibuat dengan password DB & encryption.key acak."
fi

echo "== Sertifikat HTTPS ($DOMAIN)"
# Perpanjangan otomatis (timer certbot) menghentikan nginx sebentar agar port 80 bebas.
certbot certonly --standalone -n --agree-tos -m "$EMAIL" -d "$DOMAIN" --keep-until-expiring \
  --pre-hook "$DC stop nginx || true" --post-hook "$DC start nginx || true"

echo "== Build & jalankan"
$DC up -d --build
$DC ps

echo
echo "Selesai. Cek: curl -fsS https://$DOMAIN/health"
echo "Deploy pertama? Buat tambak & owner:"
echo "  $DC exec -u www-data app php spark crab:init-tambak --company \"PT Nama\" --site \"Nama Tambak\" --location \"Kota\" --owner \"Nama Owner\" --email owner@$DOMAIN"
