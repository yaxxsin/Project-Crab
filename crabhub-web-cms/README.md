# CrabHub Web CMS

Dashboard owner & manajer CrabHub (budidaya kepiting bakau): CodeIgniter 4.7 (PHP 8.2) + PostgreSQL 16.
Spesifikasi: `../prd.md` (PRD/LLD/ERD). Rencana & realisasi per fase: `../docs/plans/`.

## Jalankan (dev)

```sh
cp .env.example .env                 # sekali; isi sesuai komentar di dalamnya
docker compose up -d --build         # app http://127.0.0.1:8080, Postgres di 127.0.0.1:5433
docker compose exec -u www-data app sh -c 'php spark migrate --all && php spark db:seed DevSeeder'
docker compose watch --no-up         # biarkan berjalan selama mengedit kode
```

Kode disalin ke dalam image (vendor dipasang saat build), bukan di-bind-mount: dari drive Windows tiap request
butuh 1–3 detik, dari filesystem container ~0,03 detik. Selama `watch` berjalan, tiap file yang diubah tersinkron
ke container dalam ~1 detik; perubahan `composer.lock` atau `Dockerfile` membangun ulang image. Edit yang dibuat
saat `watch` mati baru masuk setelah `docker compose up -d --build`. Log & cache (`writable/`) hanya ada di container:
`docker compose exec app tail -f writable/logs/log-<tanggal>.log`.

Login: di mode `development` halaman login punya tombol isi-otomatis akun contoh DevSeeder (owner, manajer, pekerja).
Reset data dev: `php spark migrate:refresh --all -f && php spark db:seed DevSeeder` di dalam container.
Tanpa data contoh (hanya tambak, akun contoh, jenis pakan stok 0 & SOP): ganti `DevSeeder` dengan `DevEmptySeeder`.

## Tes

```sh
docker compose exec -u www-data app vendor/bin/phpunit --no-coverage
```

`-u www-data` (juga untuk `spark`): file log/cache yang dibuat root tidak bisa ditulis Apache.

Tes DB memakai database terpisah `crab_erp_test` (dibuat `docker/initdb/02-test-db.sh` saat volume Postgres pertama kali dibuat).

## Struktur

- `app/Controllers/Crab/` halaman; `app/Controllers/Crab/Ajax/` data JSON `/crab/ajax/<halaman>` dan aksi tulis.
- `app/Services/Crab/` aturan bisnis per tambak (semua query difilter `company_id`/`site_id` sesi).
- `app/Filters/` login (`WebAuthFilter`) dan hak menu per metode HTTP (`MenuAccessFilter`).
- `public/assets/crab/` CSS & JS per halaman (tanpa framework/bundler).
