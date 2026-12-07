# Plan — Backend Web CrabHub (Fase 1 produk: Fondasi)

Tanggal: 07-12-2026 · Lanjutan dari `2026-12-07-web-frontend-plan.md` (Fase 0–4 selesai) ·
Sumber: `prd.md` PRD §4/§5/§8/§9, LLD §5.1/§5.3/§8/§15/§16, ERD Bagian 3.

## Tujuan

Mengganti data stub (`app/Data/stub/*.json`, `Crab\Ajax\Stub`, login demo) dengan **PostgreSQL nyata** untuk cakupan
**Fase 1 produk (web)**: akun & peran, tambak/rak/apartemen, batch, QR, SOP & ambang air, stok pakan & biaya,
input manual (F-23), Beranda & Budidaya. Kontrak JSON `/crab/ajax/<halaman>` yang sudah dipakai JS **dipertahankan**,
jadi view & JS halaman nyaris tidak berubah; yang berubah: aksi tulis yang kini hanya di memori + toast "(contoh)".

## Keputusan desain (perlu disetujui)

| # | Topik | Usulan | Alasan |
|---|---|---|---|
| K-7 | Cakupan skema | Migrasi hanya tabel yang dipakai Fase 1 web (daftar di Fase 5). Tabel mobile/sinkron/tugas/evidence/KPI (`fnd_user_tokens`, `crab_sync_logs`, `crab_task_*`, `crab_evidences`, `crab_feeding_*`, `crab_harvest_*`, `crab_batch_kpi_cache`, dst.) menyusul di plan mobile. | Migrasi berversi (S-05) bisa ditambah kapan saja; tabel tanpa pemakai = skema yang belum teruji. |
| K-8 | Login web | `fnd_user` + kolom **`email_address`** (UNIQUE, huruf kecil) untuk login web; `user_id` tetap kunci. `password_hash()` (argon2id), min 10 karakter, lockout 15 menit setelah 10 gagal (LLD §8). | Form login sudah pakai email; ERD tidak menyebut kolom email. |
| K-9 | Kolom dari frontend yang belum ada di ERD | Tambah nullable: `crab_racks.capacity INTEGER`, `crab_racks.remarks VARCHAR(500)`; `mtl_inventory_transactions.reason_code` (`rusak`/`hitung_ulang`/…) untuk adjustment. | Dipakai halaman Rak & Penyesuaian (Fase 3 frontend); pola *expand* LLD §5.4. |
| K-10 | Halaman yang datanya dari fase produk lain | **Catatan** (bentrok, foto, aktivitas) dan **Analitik** (KPI/HPP) tetap stub sampai plan mobile (Fase 2) & analitik (Fase 3), dengan pita "Data contoh" di halaman. Badge Catatan = 0. | Datanya baru ada setelah aplikasi mobile & `KpiService`; menampilkan stub bercampur data nyata membingungkan, jadi ditandai. |
| K-11 | Label QR (F-13, P0) | Dependency baru **`chillerlan/php-qrcode`** (MIT, PHP murni, keluaran SVG/PNG) untuk isi `https://<domain>/a/{apartment_code}`. PDF lewat cetak browser (CSS `@page`), bukan library PDF. | `qrSvg()` di `budidaya.js` hanya pola palsu, tidak bisa dipindai. Satu library kecil, tanpa ekstensi PHP baru. |
| K-12 | Konteks tenant | Saat login, `company_id`/`site_id` dari `fnd_user_io` disimpan di sesi; semua query lewat satu helper `tenant()` yang wajib memfilter keduanya. Satu tambak per user dulu (pemilih tambak ditunda). | LLD §8 "semua query difilter company/site"; tambak pilot cuma satu. |
| K-13 | Tes DB | DB `crab_erp_test` dibuat skrip initdb; tes fitur pakai `DatabaseTestTrait` (migrate + seed per kelas). Tes tanpa DB yang ada tetap jalan. | PRD §15: feature test DB untuk otorisasi lintas tambak & posting stok. |

## Fase 5 — Skema & data awal

| Langkah | Hasil |
|---|---|
| 5.1 Migrasi fondasi | `hr_organizations`, `hr_organization_units` (+`timezone`, `water_thresholds JSONB`, `quarantine_min_ratio`), `hr_organization_io`, `fnd_user`, `fnd_responsibility`, `fnd_resp_groups`, `fnd_menu`, `fnd_resp_role`, `fnd_user_org`, `fnd_user_io`, `fnd_doc_sequences`, `fnd_app_setting`, `xxt_audit_trail` |
| 5.2 Migrasi stok | `mtl_uom_classes`, `mtl_units_of_measure`, `mtl_items_all`, `mtl_onhand_quantities` (CHECK qty ≥ 0), `mtl_inventory_transactions`, `mtl_item_costs_history` |
| 5.3 Migrasi crab | `crab_racks`, `crab_apartments`, `crab_rack_assignments`, `crab_batch_headers_all`, `crab_batch_apartments`, `crab_cycles` (+`ux_crab_cycle_active`), `crab_stockings`, `crab_weight_samples`, `crab_mortalities`, `crab_apartment_transfers`, `crab_water_quality_logs`, `crab_task_templates` (SOP), `crab_cost_details` + index ERD §6 yang relevan |
| 5.4 Seeder | `FoundationSeeder` (menu `fnd_menu` + `fnd_resp_role` = isi `page-peran.json`, UoM, item pakan/bibit) untuk semua lingkungan; `DevSeeder` (tambak Muara Sari, 3 akun, 5 rak, 360 box, 3 batch, stok pakan) setara data stub, sandi dari `.env` `crab.seedPassword` (hanya dev) |
| 5.5 Layanan dasar | `DocSequenceService` (`FOR UPDATE`), `AuditTrail::log()` |

Selesai bila `php spark migrate --all` + seed berjalan di DB kosong, dan tes DB membuktikan constraint inti
(1 kepiting per box, stok tidak minus, kode box unik per perusahaan).

**Realisasi (07-12-2026):** migrasi `000002` fondasi, `000003` stok, `000004` crab (SQL Postgres langsung: CHECK, JSONB,
partial unique, trigger). Penyesuaian dari ERD: `hr_organization_units` + `owner_name`/`location` (kartu Profil tambak);
`hr_organization_io` berkunci `(company_id, warehouse_id)`; satu peran aktif per akun (`ux_fnd_resp_groups_active`);
id menu UI `induk.sub` = `menu_id` + `sub_menu_id`; ledger stok & `xxt_audit_trail` append-only lewat trigger;
entri lapangan web = `device_id` null (F-23). Layanan: `DocSequenceService` (UPSERT … RETURNING), `StockService::post/transfer`
(rata-rata tertimbang, `STOCK_INSUFFICIENT`), `AuditTrail::log`. `FoundationSeeder` (menu, peran, hak bawaan = matriks stub,
satuan; idempoten) dan `DevSeeder` (sandi contoh hanya dev/tes, menolak produksi; data deterministik relatif hari ini).
Tes memakai DB `crab_erp_test` (grup `tests` diturunkan dari koneksi default di `Config/Database.php`), `tests/database/SchemaTest.php`.

## Fase 6 — Auth & akses nyata

1. `Auth::attempt` → `fnd_user` + `password_verify`, lockout (K-8), pesan gagal tetap generik; `users.json` & sandi demo dihapus.
2. Sesi menyimpan `user_id`, `company_id`, `site_id`, `responsibility_id`. `WebAuthFilter` memeriksa `enabled_flag` tiap request
   → akun yang dinonaktifkan langsung keluar (F-10 "≤ 1 menit").
3. `MenuAccess::rights()` membaca `fnd_resp_role` (bukan `page-peran.json`); `MenuAccessFilter`, sidebar, dan `CH.auth.can` tidak berubah.
4. Tes: login benar/salah/lockout/nonaktif, manajer 403 (tes Fase 4 tetap lulus), user tambak lain tidak melihat data.

**Realisasi (07-12-2026):** `App\Services\UserAuth` (dipakai ulang login mobile nanti): `attempt()` dengan kode
`INVALID_CREDENTIALS`/`ACCOUNT_LOCKED`/`ACCOUNT_DISABLED`/`NO_ACCESS` (dua terakhir hanya setelah sandi benar, jadi tidak
membocorkan akun), hash tiruan untuk email tak dikenal, argon2id + rehash; `sessionUser()` = akun aktif + satu peran aktif +
tambak pertama. `WebAuthFilter` memanggil `sessionUser()` tiap request: nonaktif/dicabut → keluar, peran berubah → langsung
berlaku. `MenuAccess::rights()` membaca `fnd_resp_role` (cache per request, `forget()`). `users.json` dan sandi stub dihapus;
tombol akun contoh di login (hanya development) memakai `DevSeeder`. "User tambak lain tidak melihat data" baru bisa diuji
di Fase 7 (endpoint masih stub); Fase 6 menguji akun tanpa tambak ditolak masuk.
Temuan tambahan: (1) sesi Postgres kini `TimeZone` = zona waktu aplikasi (`Config/Database.php`, opsi koneksi), supaya
`CURRENT_TIMESTAMP` DB sama dengan `date()` PHP (ERD §1); (2) CI4 `transStrict`: setelah satu query gagal, `transComplete()`
berikutnya pada koneksi yang sama membatalkan tanpa error — `StockService`/`DevSeeder` kini melempar bila commit gagal, dan
tes mereset status transaksi di `tearDown`.

## Fase 7 — Data baca dari DB (kontrak JSON sama)

Ganti `Stub::page` per halaman dengan controller `Crab\Ajax\*` + model/service; kunci & bentuk JSON sama dengan stub
(status DB dipetakan ke label UI, mis. `OCCUPIED` → `terisi`). Urutan: `shell` → `budidaya` + `rak` → `profil` + `peran`
→ `pakan` + `penyesuaian` → `input-manual` → `beranda`. `catatan` & `analitik` tetap stub (K-10).
Tes kontrak `testAjaxReturnsPageKeys` dipertahankan, sekarang di atas DB seed.

## Fase 8 — Aksi tulis (POST) & aturan bisnis di server

Setiap aksi: `POST /crab/ajax/<halaman>/<aksi>` (CSRF header sudah ada di `CH.api`), cek hak `I/E/D` per menu,
validasi server (port validator JS yang sudah ada), Service dalam transaksi, `xxt_audit_trail`, respons format LLD §5.1.
JS mengganti mutasi memori + toast "(contoh)" dengan `CH.api(..., {method:'POST'})` lalu memuat ulang data halaman.

| Halaman | Aksi | Aturan server |
|---|---|---|
| Rak & box | tambah/ubah/hapus rak, generate box massal, hapus box | kode rak unik per tambak; kode box tak pernah dipakai ulang (high-water dari DB); hapus hanya box kosong & tanpa riwayat |
| Budidaya / Beranda | buat batch (wizard), aktivasi, pindah ke/dari karantina | `validateBatchForm`; aktivasi ditolak bila karantina < `quarantine_min_ratio`; satu box hanya di satu batch aktif; aktivasi membuat gudang virtual; nomor `CRB/{YY}{SEQ}` |
| Cetak QR | pratinjau & unduh label per rak/batch | K-11; isi QR tetap saat dicetak ulang |
| Pakan | penerimaan pakan (F-24) | `RECEIPT` → saldo & harga rata-rata tertimbang |
| Penyesuaian | posting adjustment | `validateAdjustment`; stok tidak boleh minus; `POSTED` tidak bisa diubah (koreksi = adjustment baru) |
| Input manual | tebar, bobot, cek air, mortalitas (F-23) | `validateManualEntry`; box terisi menolak tebar kedua; entri `source = web`; air di luar ambang ditandai |
| Profil | profil tambak, ambang air & SOP, tambah/nonaktifkan pekerja, penugasan rak | `validateThresholds`; nonaktif mencabut sesi; hanya hak `profil.akun` untuk akun |
| Peran | ubah matriks hak, pindah peran user | `validateRoleRights`; owner tidak bisa mencabut hak `profil.akun` miliknya sendiri |

## Fase 9 — Verifikasi & Definition of Done

1. Tes fitur DB: setiap aksi Fase 8 (sukses + tiap aturan ditolak), otorisasi lintas tambak, manajer 403 di aksi owner, idempotensi nomor dokumen.
2. Cek browser per halaman (owner & manajer): data dari DB, aksi tersimpan setelah reload, konsol bersih.
3. Hapus stub yang sudah tergantikan (`users.json`, `page-rak/penyesuaian/input-manual/peran.json`, bagian `data.json` terkait).
4. Audit keamanan ulang fokus pada endpoint POST baru (IDOR, mass assignment, SQL binding).
5. Selesai bila semua menu Fase 1 produk bekerja dengan data nyata (DoD LLD §16 yang relevan untuk web).

## Di luar cakupan plan ini

- API mobile, token perangkat, offline-sync, tugas & scheduler, foto bukti & GDrive, panen, notifikasi → plan mobile (Fase 2 produk).
- KPI/HPP, laporan PDF/XLSX, Analitik nyata → Fase 3 produk.
- `docker-compose.prod.yml`, nginx, CSP + nonce, `cookie.secure` → plan deploy.
