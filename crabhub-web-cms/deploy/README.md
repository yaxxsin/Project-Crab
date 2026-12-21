# Deploy CrabHub Web ke VPS (Docker Compose + Cloudflare Tunnel)

Untuk VPS Ubuntu 22.04/24.04 (minimal 1 vCPU, 2 GB RAM) dengan akses root lewat SSH. Tanpa nginx dan tanpa port web
terbuka: `cloudflared` membuat koneksi keluar ke Cloudflare, Cloudflare memberi HTTPS untuk domain Anda dan meneruskan
trafik ke container `app` (Apache). Isinya: `app`, `cloudflared`, `scheduler` (`crab:*`), `migrate` (sekali jalan), dan
Postgres. Foto bukti disimpan di volume permanen.

## Siapkan di Cloudflare (sekali)

1. Domain sudah dikelola Cloudflare (nameserver Cloudflare).
2. **Zero Trust › Networks › Tunnels › Create a tunnel** › pilih *Cloudflared* › beri nama (mis. `crabhub`).
   Salin **token** dari perintah instalasi yang ditampilkan (teks panjang setelah `--token`). Jangan pasang
   cloudflared dari halaman itu: `install.sh` menjalankannya sebagai container.
3. Tab **Public Hostname** › tambah: hostname `crabhub.domainanda.com`, service **HTTP** `app:80`.

## Deploy pertama

```sh
# 1. Masuk ke server (dari laptop)
ssh root@IP_VPS

# 2. Ambil kode
apt-get update && apt-get install -y git
git clone https://github.com/yaxxsin/Project-Crab.git /srv/crabhub
cd /srv/crabhub/crabhub-web-cms

# 3. Pasang Docker + firewall, buat .env.prod (password acak + token tunnel yang ditanyakan), build & jalankan
sh deploy/install.sh crabhub.domainanda.com

# 4. Buat tambak & akun owner pertama (kata sandi dicetak sekali: simpan)
docker compose -f docker-compose.prod.yml --env-file .env.prod exec -u www-data app \
  php spark crab:init-tambak --company "PT Nama" --site "Nama Tambak" --location "Kota" \
  --owner "Nama Owner" --email owner@contoh.com
```

Buka `https://crabhub.domainanda.com`, login dengan email + kata sandi dari langkah 4, lalu tambah manajer/pekerja di
**Profil › Peran & akses**. Di dasbor Cloudflare status tunnel harus **Healthy**.

Repo private? `git clone` di langkah 2 meminta login. Pakai deploy key:
`ssh-keygen -t ed25519 -f ~/.ssh/id_ed25519 -N ""`, tempel isi `~/.ssh/id_ed25519.pub` di GitHub ›
Settings › Deploy keys (read-only), lalu clone dengan `git@github.com:yaxxsin/Project-Crab.git`.

## Update ke versi terbaru

```sh
cd /srv/crabhub/crabhub-web-cms && sh deploy/update.sh
```

Migrasi database jalan otomatis (service `migrate`). Data, sesi, dan foto tetap.

## Perintah harian

Singkat dulu (di folder `crabhub-web-cms`):
`alias dc='docker compose -f docker-compose.prod.yml --env-file .env.prod --profile tunnel'`

| Perlu | Perintah |
|---|---|
| Status | `dc ps` |
| Log aplikasi / tunnel / scheduler | `dc logs -f --tail 100 app` (ganti `cloudflared`, `scheduler`) |
| Cek sehat (di server) | `curl -fsS http://127.0.0.1:8080/health` |
| Restart | `dc restart app scheduler cloudflared` |
| Backup DB manual | `dc exec -T db pg_dump -U postgres crab_erp_db \| gzip > /root/crab-$(date +%F).sql.gz` |
| Ganti token tunnel | ubah `CLOUDFLARE_TUNNEL_TOKEN` di `.env.prod`, lalu `dc up -d cloudflared` |

## Yang dibuat install.sh

- `.env.prod` (`chmod 600`, tidak di-commit): `CI_ENVIRONMENT=production`, `app.baseURL` https, `cookie.secure = true`,
  password DB dan `encryption.key` acak, CSP aktif, token tunnel. Simpan salinannya di tempat aman: tanpa
  `encryption.key` yang sama data terenkripsi tidak bisa dibaca.
- Firewall `ufw`: hanya SSH. Web tidak bisa dibuka lewat IP server; `app` hanya di `127.0.0.1:8080` untuk cek dari server.

Belum ada: backup otomatis terjadwal, monitoring uptime, CI/CD.
