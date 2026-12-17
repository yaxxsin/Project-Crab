# Desain — Uji setup produksi di Docker lokal (HTTP)

Tanggal: 17-12-2026 · Status: disetujui & diterapkan (17-12-2026; nginx lokal di port 8088 karena 80 terpakai)

## Tujuan & alasan
Web CMS Fase 1 sudah selesai, tapi baru jalan dengan setup dev. Sebelum ada VPS dan domain, setup **produksi**
(LLD §4) dicoba dulu di Docker laptop, supaya file compose produksi, image, migrasi, dan nginx sudah terbukti jalan
saat nanti dipindah ke server.

## Sasaran
- `docker-compose.prod.yml` sesuai LLD §4.1: `nginx` (satu-satunya port terbuka), `app` mode production, `migrate`
  sekali jalan, `db` tanpa port host.
- Lolos di `http://localhost`: login owner & manajer, 10 halaman tampil dari DB, aksi tulis tersimpan setelah reload,
  konsol bersih, `/health` menjawab OK.

## Bukan sasaran (sekarang)
HTTPS/Certbot, `cookie.secure`, HSTS, scheduler, backup restic, Uptime Kuma, CI/CD, staging, pembuatan akun owner
pertama di produksi. Semua masuk tahap VPS.

## Anti-sasaran
- Setup dev (`docker-compose.yml` + compose watch) jadi rusak atau lambat lagi.
- Rahasia (password DB, `encryption.key`) masuk image atau di-commit.
- File compose produksi berbeda logika antara laptop dan VPS (perbedaan hanya lewat `.env`).

## Pendekatan
| Cara | Isi | Untung / rugi |
|---|---|---|
| A. HTTPS lokal, sertifikat buatan sendiri | compose prod + override kecil untuk laptop | Semua hal keamanan teruji; ada peringatan browser |
| **B. HTTP saja (dipilih)** | compose prod tanpa blok HTTPS | Paling sederhana; `cookie.secure`/HSTS baru teruji di VPS |

Dipilih B oleh user (17-12-2026).

## Keputusan desain
- **Image:** Dockerfile yang sama, ditambah target produksi (`composer install --no-dev`, autoloader teroptimasi,
  opcache tanpa cek timestamp). Kode di dalam image, tanpa bind mount dan tanpa watch.
- **Konfigurasi:** `.env.prod` (tidak di-commit, kunci-kuncinya ditambahkan ke `.env.example`), dipasang ke `app` dan
  `migrate`. `CI_ENVIRONMENT=production`, `app.baseURL=http://localhost/`. `cookie.secure` dibaca dari `.env`:
  `false` di laptop, `true` nanti di VPS.
- **Database:** user `crab_app` (bukan superuser) tetap dibuat oleh `docker/initdb/01-app-user.sh` (hanya pembuat role);
  `02-test-db.sh` tidak dipasang di produksi. Skema lewat `php spark migrate --all` di service `migrate`; `app` menunggu
  `service_completed_successfully`. Data referensi lewat `FoundationSeeder`. Untuk uji lokal saja, data contoh diisi
  manual dengan `DevSeeder` (perintah tercatat di README).
- **nginx:** `nginx:1.27-alpine`, blok HTTP dari LLD §4.2 tanpa bagian SSL: rate limit `/login`, tolak
  `writable|.env|.git`, header `X-Content-Type-Options` & `X-Frame-Options`, `client_max_body_size 8m`, proxy ke `app`.
- **`/health`:** route publik baru, cek koneksi DB + folder `writable` bisa ditulis; JSON `200` atau `503`. Dipakai
  healthcheck `app`.
- **CSP:** diaktifkan sekarang karena tidak butuh HTTPS. View punya `<script>` inline (`layout.php`, `_partials/head.php`)
  dan satu `onclick`, jadi butuh nonce CSP bawaan CI4 dan `onclick` dipindah ke JS.
- **Log:** driver `json-file` `max-size: 10m`, `max-file: 5` di semua service; volume `writable_logs`.
- **Nama project compose terpisah** (`crabhub-prod`) dan port 80, agar bisa hidup berdampingan dengan dev (8080/5433).

## Diserahkan ke pembuat plan
Urutan langkah, isi tes otomatis untuk `/health`, format persis `.env.example`, nama target Dockerfile.

## Catatan untuk tahap VPS
Akun owner pertama di produksi belum punya jalan (FoundationSeeder tidak membuat akun; DevSeeder berisi data contoh),
jadi perlu perintah `spark` khusus saat deploy ke VPS.
