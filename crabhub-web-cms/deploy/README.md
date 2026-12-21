# Deploy CrabHub Web ke VPS (Docker Compose, HTTP)

Untuk VPS Ubuntu 22.04/24.04 (minimal 1 vCPU, 2 GB RAM) dengan akses root lewat SSH. Tanpa nginx: Apache di container
`app` dibuka langsung di port 80. Isinya: `app`, `scheduler` (`crab:*`), `migrate` (sekali jalan), dan Postgres.
Foto bukti disimpan di volume permanen.

> HTTP tidak terenkripsi: kata sandi dan cookie login lewat jaringan apa adanya. HTTPS butuh reverse proxy di depan
> `app` (dan `app.baseURL` https + `cookie.secure = true`), belum termasuk di sini.

## Deploy pertama

```sh
# 1. Masuk ke server (dari laptop)
ssh root@IP_VPS

# 2. Ambil kode
apt-get update && apt-get install -y git
git clone https://github.com/yaxxsin/Project-Crab.git /srv/crabhub
cd /srv/crabhub/crabhub-web-cms

# 3. Pasang Docker + firewall, buat .env.prod (password acak), build & jalankan
sh deploy/install.sh IP_VPS_ATAU_DOMAIN

# 4. Buat tambak & akun owner pertama (kata sandi dicetak sekali: simpan)
docker compose -f docker-compose.prod.yml --env-file .env.prod exec -u www-data app \
  php spark crab:init-tambak --company "PT Nama" --site "Nama Tambak" --location "Kota" \
  --owner "Nama Owner" --email owner@contoh.com
```

Buka `http://IP_VPS_ATAU_DOMAIN`, login dengan email + kata sandi dari langkah 4, lalu tambah manajer/pekerja di
**Profil › Peran & akses**.

Repo private? `git clone` di langkah 2 meminta login. Pakai deploy key:
`ssh-keygen -t ed25519 -f ~/.ssh/id_ed25519 -N ""`, tempel isi `~/.ssh/id_ed25519.pub` di GitHub ›
Settings › Deploy keys (read-only), lalu clone dengan `git@github.com:yaxxsin/Project-Crab.git`.

## Update ke versi terbaru

```sh
cd /srv/crabhub/crabhub-web-cms && sh deploy/update.sh
```

Migrasi database jalan otomatis (service `migrate`). Data, sesi, dan foto tetap.

## Perintah harian

Singkat dulu: `alias dc='docker compose -f docker-compose.prod.yml --env-file .env.prod'` (di folder `crabhub-web-cms`).

| Perlu | Perintah |
|---|---|
| Status | `dc ps` |
| Log aplikasi / scheduler | `dc logs -f --tail 100 app` (ganti `scheduler`) |
| Cek sehat | `curl -fsS http://<server>/health` |
| Restart | `dc restart app scheduler` |
| Backup DB manual | `dc exec -T db pg_dump -U postgres crab_erp_db \| gzip > /root/crab-$(date +%F).sql.gz` |

## Yang dibuat install.sh

- `.env.prod` (`chmod 600`, tidak di-commit): `CI_ENVIRONMENT=production`, `app.baseURL`, password DB dan
  `encryption.key` acak, CSP aktif. Simpan salinannya di tempat aman: tanpa `encryption.key` yang sama data terenkripsi
  tidak bisa dibaca.
- Firewall `ufw`: hanya SSH dan 80.

Belum ada: HTTPS, backup otomatis terjadwal, monitoring uptime, CI/CD.
