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

**Realisasi (07-12-2026):** `Crab\Ajax\Page` (menggantikan `Stub`) + `App\Services\Crab\PageData`: satu method per kunci,
semua query dibatasi `company_id`/`site_id` sesi (K-12), angka/boolean Postgres di-cast. Pemetaan: batch `ACTIVE` →
`berjalan` (urut pertama = pilihan awal topbar), SR = (ditebar − mati) ÷ ditebar; box tanpa siklus aktif → `kosong`, di rak
karantina → `perlu cek`, hari ≥ durasi → `siap panen`; bobot = sampel terakhir, kalau belum ada bobot tebar. Peringatan dari
cek air terakhir per rak yang di luar ambang, box siap panen, dan stok ≤ minimum. Stok pakan = gudang fisik tambak, pemakaian
harian = rata-rata 7 hari. Penyesuaian dari ledger `ADJUSTMENT` (nomor `ADJ/{YY}{SEQ}`; penomoran sementara di JS ikut format
ini). Riwayat input manual = 30 entri lapangan terbaru batch pilihan, `device_id` null → `web`. Catatan (`conflicts`,
`photos`, `activity`) dan Analitik (`apartments`, `costs`) tetap `data.json` dengan pita "Data contoh"; daftar batch keduanya
dari DB; badge Catatan 0. Penyesuaian frontend kecil: tugas hari ini kosong → keadaan kosong (eksekusi tugas datang dari
mobile), KPI SR Beranda dari batch, FCR "—" sampai panen, tren bobot diberi label data contoh, tombol "Tinjau" hanya bila
peringatan punya box, sisa hari pakan "—" bila pemakaian 0, bobot desimal pakai koma.
Batasan yang dicatat (`shortcut:` di kode): apartemen = kondisi box fisik saat ini, belum per batch (riwayat batch selesai
butuh data panen); riwayat penyesuaian 100 dokumen terbaru. Tes: `PageDataTest` (nilai tiap kunci, isi Peran = kontrak stub,
isolasi tambak lewat endpoint) — suite 57 tes lulus; cek browser semua halaman sebagai owner, termasuk ganti batch.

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

**Realisasi (07-12-2026):** hak diambil dari metode HTTP di `MenuAccessFilter` (POST = Tambah, PATCH = Ubah, DELETE = Hapus,
GET = Baca) atas halaman = segmen pertama setelah `crab/ajax/`; 403 ajax ikut format LLD §5.1. `Crab\Ajax\Action` (baca JSON,
validasi CI4 berpesan Indonesia, `RuleException` → `{error_code, status, message, data}`) + service per area di atas
`TenantService` (tenant sesi, satu transaksi per aksi, audit trail, kunci advisory per perusahaan untuk perubahan rak/box/batch).
Token CSRF per sesi (`regenerate = false`) karena halaman membaca token sekali dari `<meta>`. JS: `CH.send()` = kirim, toast
pesan server, muat ulang data halaman; buat/mulai batch memuat ulang halaman supaya daftar batch topbar ikut berubah.
Endpoint: `input-manual/{tebar|bobot|air|mortalitas}`, `pakan/penerimaan`, `penyesuaian` (selisih dihitung server dari stok
saat posting), `rak` (+`/{kode}`, `/{kode}/box`, `/box/{kode}`), `budidaya` (+`/mulai`, `/karantina`), `profil` (+`/ambang`),
`peran/pekerja` (+`/{id}` aktif/rak), `peran/akun/{id}`, `GET qr[?rack=]`, dan `a/{kode}` (isi label QR) → Beranda membuka box.
Data halaman baru: `thresholds`, `purchases` (riwayat pembelian dari ledger `RECEIPT`), `lastBoxNo`; `responsibilities.users`
jadi `[{id, name}]`. Aturan: box karantina ≥ rasio tambak saat generate/hapus box/hapus rak/mulai batch, box baru ikut batch
berjalan, hapus box/rak hanya bila kosong (soft delete, kode tak dipakai ulang), satu batch berjalan per tambak, mulai batch
membuat gudang virtual `VB-…` dan memakai semua box aktif, pindah karantina ke box kosong pertama rak seberang
(`crab_apartment_transfers`), tambak selalu punya ≥ 1 owner dan akun tidak bisa mengubah perannya sendiri.
Dipangkas (mode ultra, disepakati): matriks hak Peran hanya baca; tombol "Tambah catatan"/"Catat tindakan" di drawer box
dihapus; "Perbarui stok" Pakan → tautan Penyesuaian; "Tambah box" Beranda → tautan Rak & box; wizard batch tanpa jumlah
box (box fisik dikelola di Rak & box); SOP tetap pil statis; pekerja baru belum punya kredensial (plan mobile); kolom pemasok
pembelian ditulis di catatan. Tombol aksi disembunyikan memakai hak menu (`CH.auth.can`), bukan lagi `isOwner()`.
Tes: `WriteActionsTest` (tiap aksi sukses + aturan yang menolak, hak per metode, isolasi tambak, label QR) — suite 69 tes
lulus; cek browser sebagai owner (semua aksi) dan manajer (tombol akun tersembunyi, POST akun langsung 403).

## Fase 9 — Verifikasi & Definition of Done

1. Tes fitur DB: setiap aksi Fase 8 (sukses + tiap aturan ditolak), otorisasi lintas tambak, manajer 403 di aksi owner, idempotensi nomor dokumen.
2. Cek browser per halaman (owner & manajer): data dari DB, aksi tersimpan setelah reload, konsol bersih.
3. Hapus stub yang sudah tergantikan (`users.json`, `page-rak/penyesuaian/input-manual/peran.json`, bagian `data.json` terkait).
4. Audit keamanan ulang fokus pada endpoint POST baru (IDOR, mass assignment, SQL binding).
5. Selesai bila semua menu Fase 1 produk bekerja dengan data nyata (DoD LLD §16 yang relevan untuk web).

Realisasi (07-12-2026): tes aksi & otorisasi sudah di `WriteActionsTest` (Fase 8). Stub `page-rak/penyesuaian/input-manual.json`
dihapus; `page-peran.json` dipindah ke `tests/_support/peran.json` (acuan matriks hak di `SchemaTest`/`PageDataTest`, bukan data
app); `data.json` dipangkas ke kunci contoh K-10 (`apartments`, `costs`, `conflicts`, `photos`, `activity`). Audit keamanan
ulang (akses menu lewat variasi URL, isolasi tambak, CSRF, XSS tersimpan di 9 kolom teks, SQL binding): satu temuan, sandi
login gagal tersimpan di `ci_sessions` lewat `withInput()`, diperbaiki di `fcd95ab`. Cek browser owner: 10 halaman tampil
dari DB, konsol bersih. Suite 69 tes lulus. Sisa ke plan deploy: `cookie.secure`, CSP.

## Di luar cakupan plan ini

- API mobile, token perangkat, offline-sync, tugas & scheduler, foto bukti & GDrive, panen, notifikasi → plan mobile (Fase 2 produk).
- KPI/HPP, laporan PDF/XLSX, Analitik nyata → Fase 3 produk.
- Ditunda (keputusan 07-12-2026): ubah durasi & jadwal per batch (F-15) → bersama penjadwal tugas di plan mobile;
  biaya tambahan batch (F-24, `crab_cost_details`) → bersama HPP di Fase 3. Durasi tetap diisi saat batch dibuat.
- `docker-compose.prod.yml`, nginx, CSP + nonce, `cookie.secure` → plan deploy.
