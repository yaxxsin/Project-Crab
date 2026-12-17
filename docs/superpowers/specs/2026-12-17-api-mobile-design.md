# Desain — Endpoint Server untuk Aplikasi Mobile (Fase 2 produk, sisi server)

Tanggal: 17-12-2026 · Repo: `crabhub-web-cms` · Sumber: `prd.md` PRD §4/§5/§8/§10, LLD §5.1–5.4/§6/§7/§8/§15, ERD §4/§5/§6/§7/§8.
Lanjutan dari `docs/plans/2026-12-07-web-backend-plan.md` (Fase 5–9 selesai; bagian "Di luar cakupan" plan itu = isi dokumen ini).

## 1. Maksud & alasan

Pekerja tambak harus bisa mencatat dari HP Android tanpa sinyal (F-16). Aplikasi Flutter belum dibuat, dan
**owner memutuskan server disiapkan dulu sampai selesai dan teruji**, baru aplikasi digenerate di atas kontrak yang sudah jadi.
Jadi hasil pekerjaan ini: semua endpoint `/api/mobile/crab/*` di LLD §5.2, tabel pendukungnya, penjadwal tugas,
dan halaman web yang dibutuhkan untuk menindaklanjuti data dari HP (tinjau bentrok, foto, posting panen) — plus
satu dokumen kontrak API yang menjadi pegangan saat membangun aplikasi.

## 2. Sasaran, non-sasaran, anti-sasaran

**Sasaran**
- Semua endpoint LLD §5.2 berjalan, dengan format respons LLD §5.1 dan kode error bisnis `UPPER_SNAKE`.
- `offline-sync` memenuhi LLD §6: idempoten lewat `client_reference_id`, urutan resmi §6.3, `RETRY_LATER` untuk rujukan
  yang belum ada, `CONFLICT` disimpan untuk ditinjau (matriks §6.6), satu transaksi DB per item.
- Endpoint tunggal (`stocking`, `feeding`, …) dan `offline-sync` memakai **penangan yang sama** — satu aturan, dua jalur.
- Penjadwal `php spark crab:*` yang dibutuhkan agar HP punya tugas dan siklus bergerak.
- Web Catatan memakai data nyata; owner bisa menyelesaikan bentrok, melihat galeri foto, dan memposting panen draft.
- Dokumen kontrak `docs/api/mobile-api.md` (contoh request/respons + daftar kode error per endpoint).

**Non-sasaran**
- Aplikasi Flutter (plan berikutnya). Keputusan tab prototipe vs PRD ditunda ke sana.
- KPI/HPP/laba, `crab:kpi-refresh`, ekspor laporan (Fase 3).
- Pengiriman FCM dan unggah Google Drive **sungguhan** — dibuat lengkap tetapi berjalan dengan driver uji
  (mencatat ke log, tidak mengirim) sampai owner menyediakan kredensial dan memberi izin.
- iOS, aplikasi mobile owner, timbangan Bluetooth, IoT.

**Anti-sasaran** (gagal walau "jalan")
- Data lapangan hilang atau tertimpa diam-diam; kirim ulang menghasilkan baris ganda.
- Server mempercayai klien untuk role, status batch, stok, box terisi (LLD §6.1).
- Data tambak A terlihat/terubah oleh token tambak B.
- Aturan bisnis berbeda antara input manual web dan mobile.
- Token disimpan polos, `error_code: "200"` untuk error, foto dapat diakses lewat URL publik.

## 3. Batasan

- Stack & invarian `AGENT.md` §2/§5; standar S-01–S-09; keputusan D-1–D-9 final.
- Tabel & kolom mengikuti ERD §4–§6. Penyimpangan hanya *expand* (kolom nullable/tabel baru) dan dicatat di plan.
- Migrasi baru saja (`000005…`); migrasi lama tidak diubah.
- Tidak ada dependency Composer baru kecuali disetujui (tidak diperkirakan perlu: UUID dari klien, SHA-256 dari PHP).
- `docker-compose.prod.yml` dan crontab scheduler = **⚠️ tanya dulu** sebelum diubah (lihat §6.7).
- Tes jalan di DB `crab_erp_test` lewat Docker, seperti tes yang sudah ada.

## 4. Pendekatan

| | Cara | Untung | Rugi |
|---|---|---|---|
| **A (dipilih)** | Mesin sinkron dulu (token, bootstrap, `offline-sync` + idempotensi/urutan/bentrok), lalu tiap jenis transaksi ditambahkan sebagai satu penangan; endpoint tunggal = pintu lain ke penangan itu | Aturan dobel/bentrok/urutan diuji sekali, otomatis berlaku untuk semua transaksi | Transaksi pertama baru bisa dicoba setelah mesin sinkron jadi |
| B | Endpoint tunggal satu per satu, `offline-sync` belakangan | Tiap endpoint cepat terlihat | Idempotensi & bentrok harus ditambal ke semua endpoint di akhir — bagian paling rawan Fase 2 |
| C | Kontrak + respons tiruan dulu, baru isi | Mobile bisa paralel | Owner memilih server selesai dulu, jadi tiruan = kerja buangan |

Owner memilih **A, dikerjakan berurutan** (17-12-2026), beserta cakupan: penjadwal ikut, FCM/GDrive mode uji, Catatan web nyata.

## 5. Bentuk yang sudah diputuskan

### 5.1 Lapisan
- `Api\*` controller tipis (LLD §3): `CrabAuth`, `CrabMobile`, `CrabSync`, `CrabEvidence`.
- `ApiAuthFilter`: baca `Authorization: Bearer`, hash SHA-256, cari di `fnd_user_tokens` (belum dicabut, belum kedaluwarsa),
  perpanjang `expires_at` 30 hari (sliding), set `last_used_at`; lalu `UserAuth::sessionUser()` (akun aktif, satu peran, tambak)
  → konteks `apiContext()`. Gagal → 401 `TOKEN_INVALID`. Akun nonaktif → semua token dicabut (sudah ada pemicu di web, ikut cabut token).
- Cek versi: `X-App-Build` < `min_build_number` → 426 `APP_UPDATE_REQUIRED` untuk semua endpoint kecuali `login`, `app-version/check`.
- Hak per endpoint lewat `fnd_resp_role` menu `MOB` yang sudah di-seed (`m.tugas`, `m.tebar`, `m.pakan`, `m.air`, `m.mortalitas`,
  `m.panen`, `m.karantina`). Tidak berhak → 403 `FORBIDDEN`.
- Logika bisnis di `app/Services/Crab/*`. `FieldEntryService` (input manual web) **dipakai ulang**: diberi parameter
  `captured_at`, `client_reference_id`, `device_id` (default seperti sekarang untuk web), sehingga web & mobile satu aturan.

### 5.2 Mesin sinkron (`SyncService`)
- Satu peta `jenis → penangan` berurutan sesuai LLD §6.3. Item di satu kiriman diurutkan menurut peta itu lalu FIFO `captured_at`.
- Per item: cek `crab_sync_logs.client_reference_id` → sudah ada = `DUPLICATE` (sukses, kembalikan `target_id` lama).
  Jika belum: jalankan penangan dalam transaksi sendiri → catat hasil ke `crab_sync_logs` (`POSTED`/`CONFLICT`/`FAILED`/`RETRY_LATER`).
- `RETRY_LATER` **tidak** ditulis sebagai baris final (agar kiriman berikutnya diproses ulang).
- `CONFLICT` menyimpan payload utuh tanpa posting; owner memutuskan di web; keputusan dijalankan oleh penangan yang sama.
- `schema_version`: diterima N dan N-1; v1 adalah satu-satunya versi sekarang, adapter disiapkan sebagai titik sambung.
- `captured_at` dari klien; `clock_skew_sec` dihitung dari selisih jam perangkat (header/field kiriman) → > 10 menit = `sync_flag=LATE`.
- Batas ≤ 50 item per kiriman; lebih → 422 `BATCH_TOO_LARGE`.
- Respons menyertakan `sync_cursor` terbaru agar klien bisa langsung minta delta.

### 5.3 Endpoint
Semua baris LLD §5.2, dengan catatan:
- `bootstrap`: rak, box, batch aktif, siklus aktif, template, tugas hari ini s.d. +3 beserta line, saldo gudang virtual, item pakan,
  ambang air, rak tanggung jawab user (`crab_rack_assignments`), `sync_cursor`. Target ≤ 2 dtk untuk 360 box (PRD §6).
- `changes?since=`: bentuk sama dengan bootstrap, hanya baris dengan `last_update_date > since`; master tidak dihapus keras
  (`enabled_flag`), jadi penghapusan terbaca sebagai baris nonaktif.
- `logout`: cabut token perangkat itu saja.
- `device`: upsert `crab_device_registrations` + FCM token.
- `evidence/upload`: multipart; cek `client_reference_id` cocok dengan metadata, mime `image/jpeg`, ukuran maks (mis. 2 MB),
  sha256 sama; simpan di `writable/uploads/crab_evidence/{company}/{site}/{yyyy}/{mm}/` nama acak; set `RECEIVED`, `PENDING_GDRIVE`,
  `evidence_pending=false` pada tugas. Upload ulang berkas yang sudah `RECEIVED` = sukses tanpa menulis ulang.
- `task-complete`: tolak `PHOTO_REQUIRED` bila template `requires_photo` dan belum ada metadata evidence untuk tugas itu (F-02);
  tolak `SUBTASKS_INCOMPLETE` bila masih ada sub-tugas belum dicentang (F-20).
- `harvest`: line per ekor ke header `DRAFT` per batch per tanggal (dibuat bila belum ada); siklus → `HARVESTED`, box kosong (F-22, F-25).
- `feeding`: header per batch per tanggal; line per rak; potong stok gudang virtual via `StockService` (`CRAB_FEED_USAGE`);
  stok kurang → `CONFLICT: STOCK_INSUFFICIENT`; rak+tanggal sudah ada → `CONFLICT: FEEDING_DUPLICATE`.
- `water-log`: satu per rak per minggu ISO; di luar ambang → `is_out_of_range`, saran tindakan, dan notifikasi owner (F-04).

### 5.4 Tabel baru (migrasi `000005`, mengikuti ERD)
`fnd_user_tokens`, `fnd_mobile_app_versions`, `fnd_mobile_app_version_check_logs`, `crab_device_registrations`, `crab_sync_logs`,
`crab_task_headers`, `crab_task_lines`, `crab_evidences` (+ FK `receipt_evidence_id` yang tertunda), `crab_stock_transfer_headers/lines`,
`crab_feeding_headers/lines`, `crab_water_reports`, `crab_harvest_headers/lines`, `crab_notifications`, beserta index ERD §6.

### 5.5 Penjadwal (`app/Commands`)
Dalam cakupan: `crab:generate-tasks` (idempoten, `UNIQUE(batch, template, due_date)`), `crab:mark-missed`, `crab:ready-harvest`,
`crab:task-reminder` (driver uji), `crab:alert-refresh` (air di luar ambang & stok virtual menipis → `crab_notifications`),
`crab:evidence-gdrive` (driver uji, `--dry-run`). Semuanya memakai `pg_try_advisory_lock`.
F-15 (ubah durasi & jadwal pakan/cek air per batch, ditunda dari plan web) dikerjakan di sini bersama `generate-tasks`.
Di luar cakupan: `kpi-refresh`, `report-export`, `sync-health`, `cleanup` (menyusul).

### 5.6 Web
- **Catatan › Tinjau**: daftar `CONFLICT` belum diselesaikan → Terima / Gabung / Tolak + alasan (F-17), tercatat di `crab_sync_logs.resolution*` dan audit.
  "Gabung" hanya berarti untuk `FEEDING_DUPLICATE` (jumlahkan); untuk jenis lain tombol itu tidak ditampilkan.
- **Catatan › Foto bukti**: galeri per tugas/rak/box, filter tanggal & pekerja (F-12), berkas dibuka lewat `GET /crab/evidence/{id}/view` yang memeriksa tambak (LLD §6.5).
- **Catatan › Laporan air**: tandai `ACKNOWLEDGED`/`RESOLVED`.
- **Panen draft** (F-25): owner melengkapi pembeli, sopir, kendaraan, harga per kg → POST (read-only setelahnya). Diletakkan di Catatan.
- **Budidaya › Batch**: ubah durasi, jam pakan, hari cek air (F-15).
- Badge Catatan = jumlah bentrok terbuka (menggantikan 0 sekarang); pita "Data contoh" dihapus dari Catatan.

### 5.7 Data contoh & akun
`DevSeeder` diperluas: akun pekerja bisa login mobile, template SOP default (filter, cleaning, cek mortalitas pagi/sore, prepare pakan,
kasih pakan per rak, closingan, cek air mingguan) dengan `requires_photo` hanya untuk filter, cleaning, kasih pakan (F-20),
satu baris `fnd_mobile_app_versions`.

### 5.8 Aturan yang diputuskan setelah review (keputusan perancang, boleh dikoreksi owner)
- **Keputusan bentrok** — *Terima* = jalankan ulang posting sekarang; berhasil hanya bila penyebabnya sudah hilang
  (stok sudah ditambah, siklus lain di box sudah selesai), kalau belum ditolak dengan pesan dan bentrok tetap terbuka.
  Untuk `FEEDING_DUPLICATE`: *Terima* = entri baru menggantikan yang lama (lama dibalik lewat reversal stok),
  *Gabung* = jumlahkan, *Tolak* = yang lama tetap. Stok tetap tidak boleh minus dan 1 box tetap 1 kepiting di semua jalur.
- **Entri yang bergantung pada entri bentrok** (mis. bobot/mortalitas dengan `cycle_client_ref` ke tebar yang `CONFLICT`):
  tetap `RETRY_LATER` selama induknya terbuka; induk *Ditolak* → anak menjadi `FAILED: PARENT_REJECTED`;
  induk *Diterima* → anak terproses pada kiriman berikutnya. Rujukan yang tidak pernah muncul dibiarkan `RETRY_LATER`
  (dipantau `crab:sync-health` yang menyusul).
- **Batch tebar** — satu tambak bisa punya beberapa batch aktif (PRD §6). Batch ditentukan dari alokasi box
  (`crab_batch_apartments` pada batch `ACTIVE`/`HARVESTING`); `batch_header_id` dari klien hanya dicocokkan, beda → `FAILED: NOT_IN_BATCH`.
  `FieldEntryService` diubah ke aturan yang sama (web ikut).
- **Panen** — saat line diterima dari HP: siklus `HARVESTED`, box kosong (PRD §10.4). POST oleh owner mengunci header dan
  menghitung total; tidak menulis ledger stok (ERD tidak punya jenis transaksi panen). Reversal panen POSTED menyusul di Fase 3
  bersama pendapatan/KPI, karena belum ada yang memakai angka panen sebelum itu.
- **Batch ditutup** — pembanding `captured_at::date <= close_date`. Entri non-stok (bobot, mortalitas, air, tugas, foto) → diterima + `LATE`.
  Entri yang memindah stok atau populasi (`feeding`, `stock_transfer`, `harvest`, `stocking`, `transfer`) → `CONFLICT: BATCH_CLOSED` untuk ditinjau.
  Sesudah `close_date` → `FAILED: BATCH_CLOSED`.
- **Waktu** — semua waktu (`captured_at`, `sync_cursor`, kolom DB) adalah waktu lokal tambak (`Asia/Jakarta`) tanpa offset,
  sama seperti data yang sudah ada. Jam perangkat dikirim di header `X-Device-Time` setiap request; skew = selisihnya dengan jam server.
  `changes?since=` memakai `>=` dengan tumpang tindih 1 detik; klien membuang duplikat berdasarkan id.

### 5.9 Keputusan owner (17-12-2026)
- **Harga bibit**: kolom baru nullable `crab_batch_headers_all.seed_unit_cost NUMERIC(18,2)` (*expand*), diisi owner di form Buat batch
  (dan bisa diubah selama batch belum ditutup). Tebar dari HP menyalin harga itu ke `crab_stockings.seed_unit_cost`;
  batch tanpa harga → tebar tetap diterima dengan biaya 0 dan batch ditandai "harga bibit belum diisi" di web.
  Input manual web tetap boleh mengisi harga sendiri.
- **Rak per pekerja**: tidak dibatasi saat menulis. Semua pekerja tambak boleh mencatat di rak mana pun; `crab_rack_assignments`
  hanya menandai "rak saya" (tampil paling atas) di `bootstrap` dan `tasks`. Tugas `assigned_to` null terlihat oleh semua pekerja tambak.

## 6. Diserahkan ke pembangun
- Pembagian file/kelas di dalam `Services/Crab` dan nama penangan.
- Bentuk JSON detail per endpoint (asal konsisten dengan LLD §5.1/§6.2 dan dicatat di `docs/api/mobile-api.md`).
- Strategi tes per fase; wajib ada: idempotensi kirim ulang, urutan & `RETRY_LATER`, tiap jenis `CONFLICT` §6.6,
  403 lintas tambak untuk setiap endpoint, foto wajib, stok tidak minus, 426 versi lama.
- Ukuran maksimum berkas foto dan batas paginasi `history`.
- Jalur scheduler di dev: perintah `php spark crab:*` manual + service `scheduler` di `docker-compose.yml` dev.
  Menambah service di `docker-compose.prod.yml` dicatat sebagai langkah yang menunggu izin owner.

## 7. Urutan kerja (berurutan, tiap langkah teruji sebelum lanjut)
1. Migrasi tabel §5.4 + seeder.
2. Token, `login`/`logout`, `ApiAuthFilter`, `app-version/check`, `device`, `legal-context`.
3. `bootstrap`, `changes`, `apartment/{code}`.
4. `SyncService` + penangan `stocking` (pertama) + endpoint tunggal `stocking`.
5. `transfer`, `weight-sample`, `mortality`, `harvest`.
6. `stock-transfer`, `feeding`.
7. `water-log`, `water-report`, notifikasi.
8. Tugas: `generate-tasks`, `mark-missed`, `ready-harvest`, F-15, `tasks`, `task-line`, `task-complete`.
9. Foto: `evidence/meta`, `evidence/upload`, `crab:evidence-gdrive` (uji), view evidence.
10. `history`, `task-reminder`, `alert-refresh`.
11. Web Catatan (tinjau, foto, laporan air, panen draft).
12. Kontrak `docs/api/mobile-api.md` + verifikasi menyeluruh (PHPUnit penuh, uji manual dengan curl).
