# Deploy CrabHub Web ke VPS

Untuk VPS Ubuntu 22.04/24.04 (minimal 1 vCPU, 2 GB RAM) dengan akses root lewat SSH, plus domain yang
**A record**-nya sudah diarahkan ke IP VPS. Hasilnya: `https://<domain>` dengan sertifikat Let's Encrypt yang
diperpanjang otomatis, Postgres, scheduler `crab:*`, dan foto bukti di volume permanen.

## Deploy pertama

```sh
# 1. Masuk ke server (dari laptop)
ssh root@IP_VPS

# 2. Ambil kode
apt-get update && apt-get install -y git
git clone https://github.com/yaxxsin/Project-Crab.git /srv/crabhub
cd /srv/crabhub/crabhub-web-cms

# 3. Pasang semuanya: Docker, firewall, .env.prod (password acak), HTTPS, build & jalan
sh deploy/install.sh crabhub.domainanda.com email@anda.com

# 4. Buat tambak & akun owner pertama (kata sandi dicetak sekali: simpan)
docker compose -f docker-compose.prod.yml --env-file .env.prod exec -u www-data app \
  php spark crab:init-tambak --company "PT Nama" --site "Nama Tambak" --location "Kota" \
  --owner "Nama Owner" --email owner@domainanda.com
```

Buka `https://crabhub.domainanda.com`, login dengan email + kata sandi dari langkah 4, lalu tambah manajer/pekerja di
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
| Log aplikasi / nginx / scheduler | `dc logs -f --tail 100 app` (ganti `nginx`, `scheduler`) |
| Cek sehat | `curl -fsS https://<domain>/health` |
| Restart | `dc restart app nginx` |
| Backup DB manual | `dc exec -T db pg_dump -U postgres crab_erp_db \| gzip > /root/crab-$(date +%F).sql.gz` |
| Cek perpanjangan sertifikat | `certbot renew --dry-run` |

## Yang dibuat install.sh

- `.env.prod` (`chmod 600`, tidak di-commit): `CI_ENVIRONMENT=production`, `app.baseURL` https, password DB dan
  `encryption.key` acak, `cookie.secure = true`, CSP aktif, nginx mode `https`. Simpan salinannya di tempat aman:
  tanpa `encryption.key` yang sama data terenkripsi tidak bisa dibaca.
- Firewall `ufw`: hanya SSH, 80, 443.
- Sertifikat di `/etc/letsencrypt`; timer certbot memperpanjang otomatis (nginx berhenti beberapa detik saat itu).

Belum ada: backup otomatis terjadwal, monitoring uptime, CI/CD.
