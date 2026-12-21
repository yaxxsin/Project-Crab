# CrabHub Web CMS

Dashboard web owner & manajer **CrabHub** untuk budidaya kepiting bakau sistem apartemen (box) milik PT 104 Grup:
batch & box, label QR, stok pakan, input lapangan manual, profil tambak, serta peran & akses.
Pekerja lapangan memakai aplikasi mobile (repo terpisah, menyusul di plan mobile).

- Spesifikasi lengkap (PRD, LLD, ERD): [`../prd.md`](../prd.md)
- Rencana & realisasi per fase: [`../docs/plans/`](../docs/plans/)

---

## Daftar Isi

- [Persyaratan Sistem](#persyaratan-sistem)
- [Teknologi](#teknologi)
- [Struktur Direktori](#struktur-direktori)
- [Alur Request](#alur-request)
- [Modul Aplikasi](#modul-aplikasi)
- [Quick Start (Docker)](#quick-start-docker)
- [Produksi (Docker, uji lokal)](#produksi-docker-uji-lokal)
- [Konfigurasi](#konfigurasi)
- [Database](#database)
- [Autentikasi & Hak Akses](#autentikasi--hak-akses)
- [API Mobile & Penjadwal](#api-mobile--penjadwal)
- [Konvensi Kode](#konvensi-kode)
- [Menambah Halaman Baru](#menambah-halaman-baru)
- [Tes](#tes)
- [Troubleshooting](#troubleshooting)

---

## Persyaratan Sistem

| Komponen | Versi | Keterangan |
|---|---|---|
| Docker Desktop | Compose v2.22+ | Wajib untuk dev. PHP, Apache, dan PostgreSQL berjalan di container. |
| Git | 2.x | |

Tanpa Docker (tidak disarankan): PHP 8.2 dengan ekstensi `pgsql`, `pdo_pgsql`, `intl`, `zip`; Composer 2;
PostgreSQL 16; Apache dengan `mod_rewrite` dan document root `public/`.

---

## Teknologi

| Lapisan | Pilihan |
|---|---|
| Framework | CodeIgniter 4.7 (PHP 8.2), auto-routing mati: semua rute tertulis di `app/Config/Routes.php` |
| Database | PostgreSQL 16, skema lewat CI4 Migrations (SQL Postgres langsung: CHECK, JSONB, partial unique, trigger) |
| Sesi | `DatabaseHandler` (tabel `ci_sessions`) |
| Frontend | HTML dari view PHP + JavaScript & CSS polos per halaman, tanpa framework dan bundler; font disimpan lokal |
| Label QR | `chillerlan/php-qrcode` (SVG) |
| Tes | PHPUnit 10, database terpisah `crab_erp_test` |

---

## Struktur Direktori

Kode dikelompokkan **per menu sidebar**: satu folder controller per menu induk, satu controller per halaman (tab).

```
crabhub-web-cms/
├── app/
│   ├── Config/
│   │   ├── Routes.php              # semua rute, satu blok per menu
│   │   └── Filters.php             # alias filter 'auth' & 'menu'
│   ├── Controllers/
│   │   ├── BaseController.php
│   │   ├── CrabController.php      # dasar halaman: index(), data(), validasi, respons JSON
│   │   ├── Shell.php               # topbar & pencarian box (semua halaman)
│   │   ├── Login/Auth.php          # masuk & keluar
│   │   ├── Beranda/Beranda.php
│   │   ├── Budidaya/
│   │   │   ├── Batch.php           # Batch & apartemen
│   │   │   ├── Rak.php             # Rak & box
│   │   │   └── Qr.php              # Cetak QR
│   │   ├── Pakan/
│   │   │   ├── Stok.php            # Stok & pembelian
│   │   │   └── Penyesuaian.php     # Penyesuaian stok
│   │   ├── Analitik/Analitik.php
│   │   ├── Catatan/
│   │   │   ├── Tinjau.php          # Tinjau & bukti
│   │   │   └── InputManual.php     # Input manual
│   │   └── Profil/
│   │       ├── Tambak.php          # Tambak & pekerja
│   │       └── Peran.php           # Peran & akses
│   ├── Services/                   # aturan bisnis & query (tanpa HTTP)
│   │   ├── UserAuth.php            # login, lockout, akun sesi
│   │   ├── AuditTrail.php          # xxt_audit_trail
│   │   └── Crab/
│   │       ├── TenantService.php   # dasar service tulis: tenant sesi, transaksi, audit, kunci
│   │       ├── PageData.php        # semua data baca halaman (satu method per kunci JSON)
│   │       ├── BatchService.php  RackService.php  FeedService.php  StockService.php
│   │       ├── FieldEntryService.php  ProfileService.php  AccountService.php
│   │       ├── DocSequenceService.php
│   │       └── RuleException.php   # penolakan aturan bisnis → respons error
│   ├── Libraries/MenuAccess.php    # hak menu per peran dari fnd_resp_role
│   ├── Filters/
│   │   ├── WebAuthFilter.php       # wajib login, akun dibaca ulang tiap request
│   │   └── MenuAccessFilter.php    # hak menu dari metode HTTP
│   ├── Database/
│   │   ├── Migrations/             # 000001 sesi · 000002 fondasi · 000003 stok · 000004 crab
│   │   └── Seeds/                  # FoundationSeeder · DevSeeder · DevEmptySeeder
│   ├── Language/en/Validation.php  # pesan validasi berbahasa Indonesia
│   └── Views/
│       ├── app/
│       │   ├── _partials/          # head, brand, icons
│       │   ├── layout.php          # sidebar + topbar + sub-menu + panel
│       │   └── page.php            # isi halaman (digambar JS halaman)
│       ├── login/login.php
│       └── errors/                 # 403, 404, error umum
├── public/
│   ├── index.php
│   └── assets/
│       ├── crab/css/               # tokens, base, shell, + satu berkas per halaman
│       ├── crab/js/                # core.js, charts.js, + satu berkas per halaman
│       └── vendor/fonts/
├── tests/
│   ├── database/                   # skema & data baca (SchemaTest, PageDataTest)
│   ├── feature/                    # HTTP: login, hak akses, aksi tulis
│   └── _support/peran.json         # acuan matriks hak bawaan
├── docker/initdb/                  # role crab_app & DB tes, dijalankan saat volume Postgres pertama dibuat
├── Dockerfile
└── docker-compose.yml              # dev saja
```

---

## Alur Request

Setiap halaman memakai tiga jenis rute dengan pola yang sama (`App\Controllers\CrabController`):

```
Browser                     Server
───────                     ──────
GET /budidaya/rak  ───────▶ Budidaya\Rak::index()   → view app/page (layout + "Memuat…")
                            assets/crab/js/rak.js dimuat
GET /crab/ajax/rak ───────▶ Budidaya\Rak::data()    → PageData: {batches, apartments, workers, racks, lastBoxNo}
                            rak.js menggambar halaman dari JSON
POST /crab/ajax/rak ──────▶ Budidaya\Rak::create()  → validasi → RackService::add() (transaksi + audit)
                            → {error_code, status, message, data}; JS menampilkan toast lalu memuat ulang data
```

Sebelum controller jalan, filter `auth` memastikan login dan filter `menu` memeriksa hak menu halaman itu.

---

## Modul Aplikasi

| Menu › Halaman | URL | Controller | JS / CSS | Hak menu |
|---|---|---|---|---|
| Beranda | `/beranda` | `Beranda\Beranda` | `beranda` | `beranda` |
| Budidaya › Batch & apartemen | `/budidaya` | `Budidaya\Batch` | `budidaya` | `budidaya.batch` |
| Budidaya › Cetak QR (tab) | `/crab/ajax/qr` | `Budidaya\Qr` | `budidaya` | `budidaya.qr` |
| Budidaya › Rak & box | `/budidaya/rak` | `Budidaya\Rak` | `rak` | `budidaya.rak` |
| Pakan › Stok & pembelian | `/pakan` | `Pakan\Stok` | `pakan` | `pakan.stok` |
| Pakan › Penyesuaian stok | `/pakan/penyesuaian` | `Pakan\Penyesuaian` | `penyesuaian` | `pakan.penyesuaian` |
| Analitik | `/analitik` | `Analitik\Analitik` | `analitik` | `analitik` |
| Catatan › Tinjau & bukti | `/catatan` | `Catatan\Tinjau` | `catatan` | `catatan.tinjau` |
| Catatan › Input manual | `/catatan/input-manual` | `Catatan\InputManual` | `input-manual` | `catatan.manual` |
| Profil › Tambak & pekerja | `/profil` | `Profil\Tambak` | `profil` | `profil.pengaturan` |
| Profil › Peran & akses | `/profil/peran` | `Profil\Peran` | `peran` | `profil.akun` |

Daftar endpoint tiap halaman ada di docblock controller-nya dan di `app/Config/Routes.php`.
Analitik dan Catatan › Tinjau masih menampilkan keadaan kosong: isinya datang dari aplikasi lapangan (plan mobile) dan
modul analitik (Fase 3).

---

## Quick Start (Docker)

### 1. Siapkan `.env`

```sh
cp .env.example .env
```

Isi nilai yang diminta komentar di dalamnya (sandi Postgres dan role `crab_app`). `.env` tidak ikut ke image dan tidak
boleh di-commit.

### 2. Jalankan container

```sh
docker compose up -d --build        # app http://127.0.0.1:8080, Postgres 127.0.0.1:5433
```

Kode **disalin ke image**, bukan di-bind-mount: dari drive Windows tiap request butuh 1–3 detik, dari filesystem
container sekitar 0,03 detik.

### 3. Buat skema & data contoh

```sh
docker compose exec -u www-data app sh -c 'php spark migrate --all && php spark db:seed DevSeeder'
```

### 4. Sinkronkan edit kode

```sh
docker compose watch --no-up        # biarkan berjalan selama mengedit
```

Tiap berkas yang diubah tersinkron ke container dalam ±1 detik; perubahan `composer.lock` atau `Dockerfile` membangun
ulang image. Edit yang dibuat saat `watch` mati baru masuk setelah `docker compose up -d --build`.

### 5. Login

Buka `http://127.0.0.1:8080`. Di mode `development`, halaman login punya tombol isi-otomatis untuk akun contoh
`DevSeeder`: owner (`hendra@muarasari.id`) dan manajer (`nadia@muarasari.id`). Akun pekerja hanya untuk aplikasi mobile
dan ditolak di web.

### Perintah berguna

| Tujuan | Perintah |
|---|---|
| Status container | `docker compose ps` |
| Log aplikasi | `docker compose exec app tail -f writable/logs/log-<tanggal>.log` |
| Daftar rute | `docker compose exec -u www-data app php spark routes` |
| Shell PHP | `docker compose exec -u www-data app sh` |
| Query DB | `docker compose exec db psql -U postgres -d crab_erp_db` |
| Matikan | `docker compose down` (data tetap di volume `pgdata`) |

Selalu pakai `-u www-data` untuk `spark` dan `phpunit`: berkas log/cache yang dibuat root tidak bisa ditulis Apache.

## Produksi (Docker, uji lokal)

`docker-compose.prod.yml` (LLD §4.1, tanpa nginx; VPS lewat Cloudflare Tunnel) berjalan sebagai project `crabhub-prod`, terpisah dari dev:
`app` di `HTTP_PUBLISH` (lokal `127.0.0.1:8088`) dengan image target `prod` (tanpa paket dev, opcache tanpa cek timestamp),
`migrate` sekali jalan (`spark migrate --all` + `FoundationSeeder`), `scheduler` (`crab:*`), `db` tanpa port host.
Header keamanan (Apache) dan CSP aktif; foto bukti di volume `uploads`.

```powershell
Copy-Item .env.example .env.prod   # lalu isi bagian "Produksi" di kepala file, password DB & encryption.key baru
docker compose -f docker-compose.prod.yml --env-file .env.prod up -d --build
```

| Perlu | Perintah / catatan |
|---|---|
| Cek sehat | `GET /health` → `{"status":"ok","db":true,"writable":true}` (503 bila gagal) |
| Data contoh (lokal saja) | `docker compose -f docker-compose.prod.yml --env-file .env.prod exec -u www-data -e CI_ENVIRONMENT=development app php spark db:seed 'App\Database\Seeds\DevSeeder'` (DevSeeder menolak mode production) |
| Matikan | `docker compose -f docker-compose.prod.yml --env-file .env.prod down` |

Edit kode tidak tersinkron otomatis: build ulang dengan `up -d --build`. Deploy ke VPS (akun owner pertama lewat
`crab:init-tambak`): lihat [`deploy/README.md`](deploy/README.md).

---

## Konfigurasi

| Berkas | Isi |
|---|---|
| `.env` | lingkungan (`CI_ENVIRONMENT`), `app.baseURL`, zona waktu `Asia/Jakarta`, koneksi DB, sesi `DatabaseHandler`, sandi container |
| `app/Config/Database.php` | grup `tests` diturunkan dari koneksi default (DB `crab_erp_test`); `TimeZone` sesi Postgres = zona waktu aplikasi |
| `app/Config/Filters.php` | alias `auth` (WebAuthFilter) & `menu` (MenuAccessFilter); CSRF global |
| `app/Config/Routes.php` | semua rute; grup `auth` + `menu` untuk halaman setelah login; grup `api/mobile/crab` dengan filter `api` |
| `app/Config/Crab.php` | `evidenceMaxBytes` (batas foto, 2 MB), `archiveDriver` (arsip foto, `log`), `pushDriver` (push HP, `log`) |

Untuk produksi: `CI_ENVIRONMENT = production`, `app.baseURL`, dan `app.CSPEnabled` (lihat komentar di `.env.example`).
Di VPS semuanya diisi `deploy/install.sh`.

---

## Database

### Migrasi (`app/Database/Migrations/`)

| Migrasi | Isi |
|---|---|
| `000001_CreateCiSessions` | tabel sesi |
| `000002_CreateFoundationTables` | organisasi, tambak, akun, peran, menu & hak, penomoran dokumen, pengaturan, audit trail |
| `000003_CreateStockTables` | satuan, item, saldo, ledger stok (append-only), riwayat harga |
| `000004_CreateCrabTables` | rak, box, batch, siklus, tebar, bobot, mortalitas, pindah box, cek air, SOP, biaya |

### Seeder (`app/Database/Seeds/`)

| Seeder | Untuk | Isi |
|---|---|---|
| `FoundationSeeder` | semua lingkungan | menu, peran, hak bawaan, satuan (idempoten) |
| `DevSeeder` | dev & tes | tambak Muara Sari, akun contoh, 5 rak, 360 box, 3 batch, stok pakan, catatan lapangan. Menolak jalan di produksi. |
| `DevEmptySeeder` | dev | tambak & akun contoh saja; rak, box, batch, dan stok diisi lewat aplikasi |

### Reset data dev

```sh
docker compose exec -u www-data app sh -c 'php spark migrate:refresh --all -f && php spark db:seed DevSeeder'
```

Ganti `DevSeeder` dengan `DevEmptySeeder` untuk mulai dari tambak kosong.

---

## Autentikasi & Hak Akses

| Peran | Web | Hak bawaan |
|---|---|---|
| Owner (`CRAB_OWNER`) | ✓ | semua menu |
| Manajer (`CRAB_MANAGER`) | ✓ | semua menu kecuali Analitik keuangan dan Peran & kelola akun |
| Pekerja (`CRAB_WORKER`) | – | hanya menu mobile |

- **Login** (`Login\Auth`, `UserAuth`): email + kata sandi (argon2id, minimal 10 karakter), lockout 15 menit setelah
  10 kali gagal, pesan gagal tetap umum.
- **Tiap request** (`WebAuthFilter`): akun dibaca ulang dari DB. Akun yang dinonaktifkan langsung keluar, dan perubahan
  peran langsung berlaku.
- **Hak menu** (`MenuAccessFilter` + `MenuAccess`): dari `fnd_resp_role`. Metode HTTP menentukan hak yang diperiksa:
  `GET` = Baca, `POST` = Tambah, `PATCH`/`PUT` = Ubah, `DELETE` = Hapus. Controller tidak perlu memeriksa hak sendiri.
  Sidebar, tab, dan tombol di JS (`CH.auth.can`) disembunyikan dengan hak yang sama.
- **Tenant**: semua query dibatasi `company_id`/`site_id` akun sesi; akun hanya melihat tambaknya sendiri.

---

## API Mobile & Penjadwal

Kontrak lengkap untuk aplikasi lapangan: [`docs/api/mobile-api.md`](../docs/api/mobile-api.md) (header, format respons,
endpoint, payload `offline-sync`, `sync_status`, kode error, aturan foto & waktu).

- Rute `api/mobile/crab/*` memakai token perangkat (`Authorization: Bearer`, filter `api` / `ApiAuthFilter`), tanpa
  sesi dan tanpa CSRF. Token disimpan sebagai hash; berlaku 30 hari dan dicabut saat akun dinonaktifkan.
- Semua transaksi HP lewat `App\Services\Crab\Sync\SyncService` (satu penangan per jenis di `Sync/Handlers/`);
  endpoint tunggal memanggil penangan yang sama. Hasil final tercatat di `crab_sync_logs`.
- Entri `CONFLICT` diputuskan owner/manajer di **Catatan › Perlu ditinjau** (`ConflictService`).
- Foto: meta lewat sinkron, berkas lewat `POST evidence/upload`, disimpan di `writable/uploads/crab_evidence/`
  (tidak dilayani web; dilihat lewat `GET crab/evidence/{id}/view` dengan cek tambak).

Penjadwal (`crab:*`, tiap perintah memakai advisory lock Postgres supaya tidak jalan dobel). Di dev dijalankan service
`scheduler` (`docker/scheduler.sh`); **di compose produksi belum ada** (menunggu izin).

| Perintah | Jadwal dev | Isi |
|---|---|---|
| `crab:generate-tasks [--date] [--days 4]` | saat start + 00:05 | buat tugas harian dari template untuk batch berjalan |
| `crab:ready-harvest [--date]` | 00:10 | tandai siklus siap panen, beri tahu manajer |
| `crab:mark-missed [--date] [--time]` | 23:55 | tugas yang belum selesai jadi `MISSED` |
| `crab:task-reminder [--date] [--time]` | tiap 15 menit | pengingat tugas lewat 30 menit dari jamnya, lalu kirim push |
| `crab:alert-refresh [--date]` | tiap jam | stok pakan batch < 2 hari pemakaian → owner & manajer |
| `crab:evidence-gdrive [--limit] [--max-attempts] [--dry-run]` | tiap 10 menit | arsip foto (driver `log`: belum ke Google Drive) |

Jalankan manual: `docker compose exec -u www-data app php spark crab:generate-tasks --date 2026-12-22`
(opsi dipisah spasi, bukan `--opsi=nilai`). Setelah mengubah perintah, build ulang: `docker compose up -d --build scheduler`.

---

## Konvensi Kode

**Controller** (`app/Controllers/<Menu>/<Halaman>.php`)
- Turunan `CrabController`; isi properti `$page`, `$menu` (bila sub-halaman), `$title`, `$dataKeys`.
- Method aksi hanya: baca input → `check()` → panggil service → pesan sukses, dibungkus `run()`.
- Docblock kelas mendaftar semua endpoint halaman itu.

**Service** (`app/Services/Crab/`)
- Semua aturan bisnis dan query tulis. Service tulis turunan `TenantService`: satu transaksi per aksi, audit trail,
  kunci advisory per perusahaan bila perlu.
- Aturan yang dilanggar → `throw new RuleException(KODE, pesan, status)`; `run()` mengubahnya jadi respons error.
- Data baca halaman → satu method per kunci di `PageData`.

**Respons JSON** (LLD §5.1): `{error_code, status, message, data}`; error validasi membawa `data.errors` per field.

**Frontend** (`public/assets/crab/`)
- `js/<page>.js` mendaftarkan `CH.router.register('<page>', { render(root) { … } })` dan membaca `CH.data`.
- Kirim aksi dengan `CH.send(method, path, body)`: toast pesan server, lalu data halaman dimuat ulang.
- Teks dari server selalu lewat `CH.esc()`. Tidak ada `<script>` atau `onclick` inline baru.
- `css/<page>.css` hanya untuk gaya khusus halaman; warna & jarak dari `tokens.css`.

**Komentar**: Bahasa Indonesia, menjelaskan *mengapa*, dengan rujukan PRD/LLD (`F-xx`, `LLD §x`, `K-xx`) bila relevan.

---

## Menambah Halaman Baru

Contoh: halaman `contoh` di bawah menu Budidaya.

1. **Menu & hak**: tambah `budidaya.contoh` di `FoundationSeeder::MENUS` beserta hak bawaannya, lalu jalankan seeder.
2. **Hak per URL**: daftarkan di `MenuAccess::PAGE_MENU` (`'contoh' => 'budidaya.contoh'`) dan, untuk sub-halaman,
   `URI_PAGE` (`'budidaya/contoh' => 'contoh'`).
3. **Data**: tambah method per kunci baru di `PageData`.
4. **Controller**: `app/Controllers/Budidaya/Contoh.php`, turunan `CrabController`, dengan `$page = 'contoh'`,
   `$menu = 'budidaya'`, `$title`, `$dataKeys`, dan method aksi bila ada. Aturan bisnis masuk ke service.
5. **Rute**: blok baru di `app/Config/Routes.php` (halaman, `crab/ajax/contoh`, aksi).
6. **Tab**: tambah ke `$subpages['budidaya']` di `app/Views/app/layout.php`.
7. **Frontend**: `public/assets/crab/js/contoh.js` (dan `css/contoh.css` bila perlu).
8. **Tes**: kunci data di `PageDataTest`, aksi & hak di `WriteActionsTest`.

---

## Tes

```sh
docker compose exec -u www-data app vendor/bin/phpunit --no-coverage
```

| Folder | Isi |
|---|---|
| `tests/database/SchemaTest.php` | constraint skema (1 kepiting per box, stok tidak minus, kode unik) dan hak bawaan |
| `tests/database/PageDataTest.php` | nilai tiap kunci data halaman dan isolasi tambak |
| `tests/feature/WebAuthTest.php` | login, lockout, akun nonaktif, hak menu per peran, kontrak kunci data |
| `tests/feature/WriteActionsTest.php` | tiap aksi tulis: sukses, tiap aturan yang menolak, hak per metode, isolasi tambak |
| `tests/feature/Api/` | API mobile: login & token, bootstrap, mesin sinkron (dobel, urutan, bentrok, galat), tiap jenis transaksi, tugas, foto, riwayat |
| `tests/feature/SchedulerTest.php`, `ConflictReviewTest.php` | perintah `crab:*`; keputusan bentrok, laporan air, posting panen |

Tes DB memakai database terpisah `crab_erp_test` (dimigrasi dan di-seed per kelas tes), jadi data dev tidak tersentuh.

---

## Troubleshooting

**Container `app`/`db` berhenti (mis. setelah Docker Desktop restart).**
Jalankan `docker compose up -d`. Bila ada edit selama container mati, pakai `docker compose up -d --build`.

**Perubahan kode tidak terlihat.**
`docker compose watch --no-up` tidak berjalan. Nyalakan lagi, atau bangun ulang dengan `docker compose up -d --build`.

**`Permission denied` di `writable/logs` atau `writable/cache`.**
Ada perintah yang dijalankan sebagai root. Ulangi dengan `-u www-data`, atau perbaiki dengan
`docker compose exec app chown -R www-data:www-data writable`.

**Tes gagal: database `crab_erp_test` tidak ada.**
DB tes hanya dibuat saat volume Postgres pertama kali dibuat. Buat manual tanpa menghapus data dev:
`docker compose exec db sh /docker-entrypoint-initdb.d/02-test-db.sh`.

**Port 5432 sudah dipakai.**
Compose memakai port host `5433` supaya tidak bentrok dengan Postgres lokal.

**Login: "Akun ini belum punya peran atau tambak".**
DB belum di-seed, atau akun tidak punya `fnd_resp_groups`/`fnd_user_io` aktif. Jalankan langkah 3 Quick Start.

**Halaman "Akses ditolak" (403).**
Peran akun tidak punya hak menu itu. Cek matriks di Profil › Peran & akses (login sebagai owner).

**Halaman 404.**
Auto-routing mati; rute harus terdaftar di `app/Config/Routes.php`. Cek dengan `php spark routes`.
