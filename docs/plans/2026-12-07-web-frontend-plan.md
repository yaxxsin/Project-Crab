# Plan — Frontend Web CrabHub (CI4 Views) dari Mockup Desktop

Tanggal: 07-12-2026 · Sumber: `prd.md` (LLD §2, §3, §5.3), mockup `design/desktop/` + `design/shared/`

## Tujuan

Memindahkan mockup desktop (HTML/CSS/JS statis, SPA berbasis `#hash`) menjadi halaman **CodeIgniter 4 Views**
di `crabhub-web-cms/`, **frontend-first**: semua halaman jalan dengan **data stub** lewat endpoint
`/crab/ajax/...`, sehingga tahap backend tinggal mengganti isi endpoint tanpa menyentuh view/JS.

## Keputusan desain (perlu disetujui)

| # | Topik | Usulan | Alasan |
|---|---|---|---|
| K-1 | Gaya visual | Pakai **CSS mockup apa adanya** (`tokens.css`, `base.css`, `shell.css`, per-menu). Bootstrap 5 **tidak** dipakai untuk layout/tema; hanya bila butuh komponen JS yang belum ada di `core.js`. | Mockup sudah final & punya tema terang/gelap; menimpa dengan Bootstrap = kerja ulang dan tampilan berubah. |
| K-2 | Grafik | Tetap pakai `shared/charts.js` (SVG buatan sendiri) untuk tahap ini; Chart.js 4 (PRD §2) hanya jika grafik baru butuh fitur yang tidak ada. | Sudah jadi & cocok dengan desain; nol dependensi. Menyimpang dari PRD → dicatat. |
| K-3 | jQuery / DataTables / SweetAlert2 | jQuery 3.7 + DataTables untuk tabel besar (apartemen 360 baris, pekerja, laba per apartemen). Konfirmasi tetap pakai modal `CH.ui` mockup; SweetAlert2 ditunda. | Sesuai PRD untuk tabel; modal mockup sudah konsisten dengan desain. |
| K-4 | Navigasi | SPA `#hash` → **multi-page** CI4 (satu route per menu). `core.js` router dibuang, `CH.ui` (toast, drawer, modal, tabs) dan `CH.theme` dipertahankan. | Auth & `MenuAccessFilter` per halaman (PRD §5.3) butuh route server. |
| K-5 | Aset | Semua vendor & **font** di `public/assets/` (bukan CDN Google Fonts). | PRD: aset vendor lokal + CSP dasar. |
| K-6 | Login | Form login mockup → POST ke `/login` (session CI4); `shared/auth.js` (akun demo di browser) **dihapus**. Tahap frontend: controller login stub menerima akun demo dari seeder. | `auth.js` sendiri ditandai shortcut khusus prototipe. |

## Fase 0 — Prasyarat env (tertunda dari sesi ini)

1. Selesaikan `crabhub-web-cms/`: `docker compose build`, `composer create-project codeigniter4/appstarter` (pin `~4.7.0`; semua 4.5.x diblokir Composer karena advisory keamanan),
   `.env.example` + `.env` (LLD §4.4), `php spark key:generate`.
2. Tambah `.claude/launch.json` entri `crabhub-web` (port 8080) untuk preview.
3. Selesai bila `http://127.0.0.1:8080` menampilkan halaman awal CI4 dan koneksi ke Postgres OK.

## Fase 1 — Kerangka (layout & aset)

| Langkah | Hasil |
|---|---|
| 1.1 Salin aset | `public/assets/crab/css/{tokens,charts,base,shell,…}.css`, `public/assets/crab/js/{core,charts,trend-data}.js`, font self-host, vendor jQuery/DataTables |
| 1.2 Layout | `app/Views/layouts/app.php` (sidebar, topbar: pemilih batch, cari kode, notifikasi; slot konten; `renderSection('scripts')`) |
| 1.3 Partial | `Views/partials/icons.php` (sprite SVG dari `index.html`), `sidebar.php` (menu dari array sementara, nanti `fnd_menu`), `topbar.php` |
| 1.4 Core JS | `core.js` tanpa router; tambah `CH.api(path)` = `fetch` + JSON + toast error, dipakai semua halaman |
| 1.5 Login | `Views/auth/login.php` dari blok `#login` + `login.css`/`login.js` (submit form biasa, CSRF) |
| 1.6 Halaman error | 403/404 dengan shell yang sama (belum ada di mockup) |

## Fase 2 — Halaman dari mockup (urut prioritas Fase 1 produk)

Pola tiap halaman: `Controllers/Crab/<X>.php::index()` render view → JS halaman memanggil `CH.api('/crab/ajax/<x>/...')`
→ `Controllers/Crab/Ajax/<X>.php` mengembalikan **stub JSON** dari `app/Data/stub/*.json` (pindahan `data.js`).

| # | Menu (PRD §5.3) | Sumber mockup | Endpoint stub (kontrak awal) |
|---|---|---|---|
| 2.1 | Beranda (`Crab\Dashboard`) | `beranda.js/.css` | `dashboard/kpi`, `dashboard/map`, `dashboard/alerts`, `dashboard/tasks`, `dashboard/trend` |
| 2.2 | Budidaya › Batch (`Crab\Batch`) | `budidaya.js` (daftar + wizard) | `batches`, `batches/create` (validasi: port `validateBatchForm`) |
| 2.3 | Budidaya › Apartemen & Cetak QR (`Crab\Apartment`, `Crab\QrLabel`) | `budidaya.js` (tabel, pratinjau QR) | `apartments?rack=&status=`, `qr/preview?rack=` |
| 2.4 | Stok › Pakan (`Crab\Stock`) | `pakan.js/.css` | `stock/balance`, `stock/receipts` |
| 2.5 | Pengaturan + Setup User (`Crab\Setting`, `Setup\User`) | `profil.js` (profil tambak, ambang air & SOP, pekerja) | `settings/thresholds` (port `validateThresholds`), `users` |
| 2.6 | Catatan › Perlu Ditinjau / Foto Bukti / Aktivitas (`Crab\SyncReview`, `Crab\Evidence`) | `catatan.js` | `sync/conflicts`, `sync/conflicts/{id}/resolve` (port `resolveConflict`), `evidence`, `activity` |
| 2.7 | Analitik (`Crab\Analytics`) | `analitik.js` | `analytics/summary`, `analytics/profit` (port `profitOf`), unduh PDF/XLSX = stub toast |

**Realisasi (07-12-2026):** kontrak disederhanakan menjadi **satu GET per halaman** `/crab/ajax/<halaman>?batch=<id>`
(+ `/crab/ajax/shell` untuk topbar & badge, `/crab/ajax/apartments` untuk pencarian). Kunci data per halaman ada di
`app/Controllers/Crab/Ajax/Stub.php` (`PAGES`). Aksi tulis (tambah box, buat batch, tinjau entri, dll.) masih di memori
halaman + toast "(contoh)"; endpoint POST-nya dibuat di tahap backend.

Fungsi validasi mockup (`validateBatchForm`, `validateThresholds`, `resolveConflict`, `profitOf`) tetap di JS untuk UX,
**dan** jadi spesifikasi validasi server di tahap backend.

## Fase 3 — Halaman baru (tidak ada di mockup, desain mengikuti gaya mockup)

| # | Menu | Isi minimal |
|---|---|---|
| 3.1 | Catatan › Input Manual (`Crab\ManualEntry`, F-23, **P1 Fase 1**) | form tebar, bobot, cek air, mortalitas; entri bertanda sumber `web` |
| 3.2 | Budidaya › Rak & Box | CRUD rak, generate box massal (mockup hanya punya tombol "Tambah box" di peta) |
| 3.3 | Stok › Adjustment | form penyesuaian saldo pakan |
| 3.4 | Setup › Responsibility | peran & akses menu (`fnd_resp_role`), penugasan rak |

Sebaiknya 3.1–3.2 dirancang dulu di `design/desktop/` (mockup statis) agar disetujui sebelum di-port.

**Realisasi (07-12-2026):** langsung dibangun di CI4 dengan gaya mockup (tanpa mockup statis terpisah), sebagai sub-halaman
dengan baris tab di bawah topbar: `/budidaya/rak`, `/pakan/penyesuaian`, `/catatan/input-manual`, `/profil/peran`.
Data contoh tambahan di `app/Data/stub/page-<halaman>.json`. Validator murni: `validateManualEntry`, `validateAdjustment`,
`validateRack`, `validateGenerateBoxes`, `validateRoleRights` (spesifikasi validasi server di tahap backend).
Catatan untuk backend: `CH.racks()` dan logika karantina di `data.js`/`beranda.js` masih menganggap hanya rak bernama
`Karantina` sebagai karantina dan hanya rak yang punya box; tahap backend sebaiknya memakai `crab_racks.is_quarantine`.

## Fase 4 — Peran & verifikasi

1. **Peran**: manager tidak melihat Analitik keuangan & Kelola akun (PRD §3). Tahap frontend: sidebar disaring dari array peran stub; tahap backend: `MenuAccessFilter`.
2. **Cek di browser** (preview `crabhub-web`, port 8080) per halaman: tampilan sama dengan mockup, tema terang/gelap, lebar ≥1280 px dan <1100 px (sidebar ikon), konsol bersih, semua panggilan `/crab/ajax/*` 200.
3. **Selesai** bila semua menu PRD §5.3 bisa diklik dengan data stub dan tidak ada sisa `#hash`/`auth.js`.

**Realisasi (07-12-2026):** `App\Libraries\MenuAccess` membaca matriks hak (stub `page-peran.json`, cerminan `fnd_resp_role`)
dan dipakai oleh `MenuAccessFilter` (403 halaman / 403 JSON di `/crab/ajax/*`), layout (sidebar & tab), serta
`CH.auth.can(menuId, flag)` di JS. Manajer: tanpa `analitik` dan `profil.akun` (tambah/nonaktifkan pekerja tersembunyi).

**Audit keamanan (07-12-2026):** tidak ada bypass `MenuAccessFilter` (26 variasi URL diuji). Perbaikan: login stub hanya
di `development`/`testing` (`Auth::stubLoginAllowed`); semua data server yang masuk HTML lewat `esc()` (teks dari HP
pekerja tampil ke owner), `fmt.g` memaksa angka. Untuk deploy: `cookie.secure=true`, `app.proxyIPs`, dan CSP dengan
nonce (dua skrip inline) — lihat `.env.example`.

## Di luar cakupan plan ini

- Backend nyata (migrasi, model, service, auth token mobile) — plan terpisah setelah frontend disetujui.
- Layout HP untuk owner (PRD: web responsif cukup ≥1100 px dulu), notifikasi push, aplikasi mobile Flutter.
