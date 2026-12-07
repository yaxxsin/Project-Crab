# Dashboard Owner Desktop Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Membangun mockup interaktif dashboard owner desktop (5 menu) dalam folder `design/desktop/`, dan memisahkan mockup mobile ke `design/mobile/` dengan token visual bersama.

**Architecture:** Situs statis tanpa build. `design/shared/tokens.css` menampung token desain; `mobile/` dan `desktop/` memuatnya. Desktop memakai skrip biasa (bukan ES module, agar tetap jalan lewat server sederhana maupun `file://`) dengan namespace global `CH`: `data.js` (data contoh), `core.js` (router, tema, toast, drawer, modal), dan satu berkas JS + CSS per menu.

**Tech Stack:** HTML, CSS (custom properties), JavaScript vanilla, SVG inline, Google Fonts (Bricolage Grotesque, Plus Jakarta Sans, JetBrains Mono). Pratinjau: `python -m http.server 8123 --directory design`.

**Spec:** `docs/superpowers/specs/2026-11-03-owner-desktop-dashboard-design.md`

## Global Constraints

- Tanpa framework, tanpa pustaka JS/CSS eksternal; hanya Google Fonts.
- Font minimum 12px, target klik minimal 36px, tema terang dan gelap lewat `data-theme` pada `<html>`.
- Layout utama untuk ≥1280px; di <1100px sidebar menciut menjadi ikon; tanpa overflow horizontal pada 1100/1280/1536px.
- Data contoh: Muara Sari, Batch B-2026-01, 360 apartemen, hari ke-18 dari 30, 342 terisi, 12 kosong, SR 94,2%, FCR 2,3, siap panen 6 (sama dengan mobile).
- Ambang air: suhu 26–32 °C, salinitas 15–30 ppt, DO ≥ 4 mg/L. Jadwal SOP: pakan 1× per hari, cek air 1× per minggu.
- Tombol aksi (simpan/unduh/terima/tolak) hanya memunculkan toast; tidak ada penyimpanan data.
- Folder bukan repo git: langkah "Commit" diganti "Simpan checkpoint" (salin `design/` ke scratchpad bila perlu) dan tidak memakai git.
- Bahasa antarmuka: Indonesia.

## Review Focus

- Peta carapace 360 titik dan tabel apartemen harus tetap responsif saat filter menghasilkan 0 baris (tampilkan keadaan kosong, bukan tabel hampa).
- Pengurutan tabel dengan bobot kosong ("—" untuk apartemen kosong) tidak boleh menaruh nilai kosong di tengah urutan.
- Wizard Buat batch menolak jumlah apartemen 0, negatif, bukan angka, atau >999, dengan pesan jelas; Enter di kolom tidak memicu kirim ganda.
- Drawer dan modal menutup dengan Esc dan klik latar, mengembalikan fokus ke pemicunya, dan tidak membiarkan halaman di belakangnya ter-scroll.
- Grafik SVG (tren bobot, donat biaya) memakai token warna sehingga terbaca di tema gelap; kontras teks label ≥ 4,5:1.
- Pratinjau QR 360 label dipaginasi per rak (4 lembar), bukan satu daftar panjang.
- Mobile tetap utuh setelah dipindah: CSS/JS termuat dari path baru, tema gelap tidak hilang karena token dipisah.

---

## File Structure

```
design/
  index.html                      halaman pilihan (tautan ke mobile & desktop)
  shared/tokens.css               token dari styles.css mobile (:root + [data-theme="dark"])
  mobile/                         index.html, styles.css, app.js, README.md (dipindah)
  desktop/
    index.html                    kerangka: sidebar, topbar, #view, #drawer, #modal, #toast
    css/base.css                  reset, tipografi, komponen dasar (kartu, tabel, pill, tombol, tab)
    css/shell.css                 sidebar, topbar, grid konten, drawer, modal, toast, breakpoint
    css/{beranda,budidaya,analitik,catatan,profil}.css
    js/data.js                    CH.data, CH.fmt
    js/core.js                    CH.router, CH.theme, CH.ui, CH.store
    js/{beranda,budidaya,analitik,catatan,profil}.js   CH.pages.<id>
    README.md
```

---

### Task 1: Pisahkan mobile, token bersama, halaman pilihan

**Files:**
- Create: `design/shared/tokens.css`, `design/index.html`
- Move: `design/{index.html,styles.css,app.js,README.md}` → `design/mobile/`
- Delete: `design/css/`
- Modify: `design/mobile/index.html` (link CSS), `design/mobile/styles.css` (hapus blok token), `.claude/launch.json` (tetap `--directory design`), `design/mobile/README.md` (path run)

**Interfaces:**
- Produces: `shared/tokens.css` mendefinisikan semua custom property (`--font-*`, `--canvas`, `--bg`, `--surface*`, `--text*`, `--line*`, `--primary*`, `--tide*`, `--accent*`, `--amber*`, `--danger*`, `--success*`, `--hero-*`, `--radius-*`, `--shadow-*`) di `:root` dan `[data-theme="dark"]`; dipakai Task 2–7.

- [ ] **Step 1: Catat baseline** — buka `http://localhost:8123/` (sebelum dipindah) di 360, 820, 1280px dan simpan screenshot Beranda terang dan gelap sebagai pembanding.
- [ ] **Step 2: Pindahkan berkas** mobile ke `design/mobile/`, hapus `design/css/`; ubah `<link rel="stylesheet" href="styles.css">` agar didahului `<link rel="stylesheet" href="../shared/tokens.css">`.
- [ ] **Step 3: Pisahkan token** — potong blok `:root{…}` dan `[data-theme="dark"]{…}` paling atas `mobile/styles.css` (properti font, warna, radius, bayangan; bukan reset/elemen) ke `shared/tokens.css`; biarkan sisanya.
- [ ] **Step 4: Buat `design/index.html`** — halaman sederhana dengan dua kartu tautan (`mobile/` "Aplikasi pekerja" dan `desktop/` "Dashboard owner"), memakai `shared/tokens.css`.
- [ ] **Step 5: Verifikasi regresi mobile** — buka `/mobile/` di 360, 820, 1280px terang dan gelap; jalankan snippet overflow di konsol browser:
  `[...document.querySelectorAll('.screen.is-active *')].filter(e=>e.getBoundingClientRect().right>innerWidth+1).length` → harus `0`; tidak ada 404 di tab jaringan (`read_network_requests`). Bandingkan dengan screenshot Step 1: tampilan identik.
- [ ] **Step 6: Simpan checkpoint** (salin `design/` ke scratchpad).

### Task 2: Kerangka desktop, data contoh, inti UI

**Files:**
- Create: `design/desktop/index.html`, `css/base.css`, `css/shell.css`, `js/data.js`, `js/core.js`, `README.md`

**Interfaces:**
- Produces (`js/data.js`): `CH.data = { farm:{name,owner,location}, batches:Batch[], apartments:Apartment[360], alerts:Alert[], workers:Worker[], tasksToday:Task[], weeklyWeights:number[6], costs:{bibit,pakan,operasional}, conflicts:Conflict[], photos:Photo[], activity:ActivityEntry[] }`; `Apartment = {code:string, rack:'A'|'B'|'C'|'D', status:'terisi'|'kosong'|'siap panen'|'perlu cek', weightG:number|null, day:number|null, lastFeed:string|null, lastWaterCheck:string|null, costIdr:number, revenueIdr:number|null}`; `CH.fmt.idr(n:number):string` ("Rp 1.250.000"), `CH.fmt.g(n:number|null):string` ("118 g" / "—").
- Produces (`js/core.js`): `CH.router.register(id:string, page:{render(root:HTMLElement):void})`, `CH.router.go(id:string):void` (hash `#beranda`…), `CH.ui.toast(message:string):void`, `CH.ui.drawer.open(title:string, bodyHtml:string, trigger?:HTMLElement):void` / `.close():void`, `CH.ui.modal.open(title:string, bodyHtml:string, trigger?:HTMLElement):HTMLElement` / `.close():void`, `CH.theme.toggle():void` (persist `localStorage` dalam try/catch), `CH.store.batchId:string` + event `ch:batchchange` pada `document`.
- Consumes: token dari Task 1.

- [ ] **Step 1: `data.js`** — buat data sesuai Global Constraints: 360 apartemen (342 terisi, 12 kosong; 6 siap panen, beberapa perlu cek) dibangkitkan deterministik (tanpa `Math.random` tak berbiji) di 4 rak ×90; 3 batch (B-2026-01 berjalan hari 18/30; dua lainnya selesai/direncanakan); 3 peringatan (termasuk "Oksigen rendah di Rak C-03"); 4 pekerja; 4 tugas hari ini; bobot mingguan `[42,58,74,92,106,118]`; 5 entri bentrok, 12 foto, 15 entri aktivitas.
- [ ] **Step 2: `index.html`** — struktur: `<aside id="sidebar">` (logo, nama tambak, `<nav>` lima tautan `#beranda|#budidaya|#analitik|#catatan|#profil`, kartu pengguna, sakelar tema), `<header id="topbar">` (judul `#pageTitle`, `<select id="batchSelect">`, kolom cari, tombol lonceng dengan lencana), `<main id="view">`, `<div id="drawer">`, `<div id="modal">`, `<div id="toast">`; muat `../shared/tokens.css`, `css/*.css`, lalu skrip `data.js`, `core.js`, semua `js/<menu>.js`.
- [ ] **Step 3: `base.css` + `shell.css`** — komponen dasar (`.card`, `.kpi`, `.pill`, `.btn`, `.btn--primary`, `.table`, `.tabs`) memakai token; grid 12 kolom (`.grid`, `.col-4/6/8/12`), sidebar 240px, `@media (max-width:1099px)` sidebar 72px hanya ikon, drawer 480px dari kanan, modal terpusat, toast kanan-bawah.
- [ ] **Step 4: `core.js`** — implementasikan Interfaces di atas; router membaca `location.hash`, default `#beranda`, menandai tautan aktif (`aria-current="page"`), mengubah `#pageTitle`; drawer/modal: Esc dan klik latar menutup, fokus dikembalikan ke `trigger`, `body` diberi kelas `no-scroll` saat terbuka; `batchSelect` mengubah `CH.store.batchId` dan men-dispatch `ch:batchchange`.
- [ ] **Step 5: Verifikasi** — buka `/desktop/` di 1280px: lima tautan berpindah hash dan judul berganti (halaman menampilkan placeholder "Segera" dari `register` sementara), sakelar tema bekerja dan bertahan setelah muat ulang, sidebar menciut di 1000px, `read_console_messages` bersih, overflow horizontal `0`.
- [ ] **Step 6: Simpan checkpoint.**

### Task 3: Menu Beranda

**Files:**
- Create: `design/desktop/css/beranda.css`, `js/beranda.js`

**Interfaces:**
- Consumes: `CH.data`, `CH.fmt`, `CH.router.register`, `CH.ui.drawer.open`, `CH.ui.toast`, `CH.store`.
- Produces: `CH.pages.beranda = { render(root) }` terdaftar sebagai `'beranda'`; fungsi `CH.ui.openApartmentDrawer(code:string, trigger?:HTMLElement):void` (didefinisikan di `beranda.js`, dipakai Task 4).

- [ ] **Step 1: Render KPI** — empat kartu: terisi 342/360, SR 94,2%, FCR 2,3 (dengan penanda target 2,0–2,8), siap panen 6.
- [ ] **Step 2: Peta carapace** — 4 rak × 90 titik (`<button>` per titik, `aria-label` memuat kode dan status, warna menurut status via token); klik memanggil `CH.ui.openApartmentDrawer`.
- [ ] **Step 3: Drawer apartemen** — implementasikan `openApartmentDrawer`: kode, rak, status, bobot, hari ke-, pakan/cek air terakhir, mini-sparkline bobot (SVG), tombol "Catat tindakan" → toast.
- [ ] **Step 4: Peringatan dini** — daftar `CH.data.alerts` dengan tombol Tinjau (membuka drawer apartemen terkait atau toast); keadaan kosong bila 0 peringatan.
- [ ] **Step 5: Kepatuhan tugas & tren bobot** — tabel pekerja × tugas hari ini (selesai/belum, ikon foto bukti) dan grafik garis SVG dari `weeklyWeights` (label M1–M5, Kini; warna dari token).
- [ ] **Step 6: Verifikasi** — di 1280px terang dan gelap: titik peta membuka drawer yang menutup dengan Esc dan fokus kembali ke titik; angka KPI cocok dengan Global Constraints; label grafik terbaca di gelap; konsol bersih; overflow `0`. Test fokus: setelah Esc, `document.activeElement` adalah titik pemicu.
- [ ] **Step 7: Simpan checkpoint.**

### Task 4: Menu Budidaya

**Files:**
- Create: `design/desktop/css/budidaya.css`, `js/budidaya.js`

**Interfaces:**
- Consumes: `CH.data.batches`, `CH.data.apartments`, `CH.ui.openApartmentDrawer`, `CH.ui.modal.open`, `CH.ui.toast`, event `ch:batchchange`.
- Produces: `CH.pages.budidaya = { render(root) }`; pure function `validateBatchForm(input:{count:string, days:string}):{ok:boolean, errors:{count?:string, days?:string}}` (di `budidaya.js`, dapat diuji dari konsol): `count` harus bilangan bulat 1–999, `days` bilangan bulat 15–60 (default form 360 dan 30).

- [ ] **Step 1: Test `validateBatchForm` di konsol** (dijalankan lewat `javascript_tool` setelah muat): `validateBatchForm({count:'360',days:'30'}).ok===true`; `{count:'0'}`, `{count:'-5'}`, `{count:'abc'}`, `{count:'1000'}` masing-masing `ok===false` dengan `errors.count` terisi; `{count:'360',days:'10'}` → `errors.days`. Jalankan dulu sebelum implementasi: harus gagal ("not defined").
- [ ] **Step 2: Implementasikan `validateBatchForm`** lalu jalankan ulang test Step 1: semua lulus.
- [ ] **Step 3: Daftar batch** — kartu/tabel batch dengan status, hari ke-, jumlah apartemen; baris batch aktif ditandai; tombol **Buat batch**.
- [ ] **Step 4: Wizard Buat batch** — modal 3 langkah (jumlah apartemen + masa pembesaran, pratinjau penomoran rak otomatis, konfirmasi); memanggil `validateBatchForm`, menampilkan galat per kolom, Enter tidak mengirim ganda (tombol dinonaktifkan setelah kirim); selesai → toast "Batch dibuat (contoh)".
- [ ] **Step 5: Tabel apartemen** — filter rak (A–D/semua) dan status, kolom kode, bobot (`CH.fmt.g`), hari ke-, pakan & cek air terakhir; urut kolom bobot/hari dengan nilai `null` selalu terakhir (naik maupun turun); klik baris → `openApartmentDrawer`; hasil 0 baris menampilkan keadaan kosong "Tidak ada apartemen yang cocok" dengan tombol Reset filter.
- [ ] **Step 6: Cetak QR** — tab/tombol "Cetak QR" membuka pratinjau lembar label (kode + kotak QR bergaya SVG), dipaginasi per rak (4 lembar, navigasi sebelumnya/berikutnya), tombol Unduh/Cetak → toast.
- [ ] **Step 7: Verifikasi** — filter yang menghasilkan 0 baris, urutan bobot dengan "—" di akhir, wizard menolak input buruk, pratinjau QR menunjukkan 4 lembar; terang/gelap; konsol bersih; overflow `0`.
- [ ] **Step 8: Simpan checkpoint.**

### Task 5: Menu Analitik

**Files:**
- Create: `design/desktop/css/analitik.css`, `js/analitik.js`

**Interfaces:**
- Consumes: `CH.data.costs`, `CH.data.apartments` (`costIdr`, `revenueIdr`), `CH.fmt.idr`, `CH.ui.toast`.
- Produces: `CH.pages.analitik = { render(root) }`; `profitOf(a:Apartment):number|null` (`revenueIdr - costIdr`, `null` bila `revenueIdr` null).

- [ ] **Step 1: Test `profitOf` di konsol:** apartemen `{costIdr:60000,revenueIdr:85000}` → `25000`; `{costIdr:60000,revenueIdr:null}` → `null`; rugi `{costIdr:90000,revenueIdr:70000}` → `-20000`. Jalankan: gagal; implementasikan; jalankan: lulus.
- [ ] **Step 2: KPI** — HPP per ekor, total biaya, margin (%), laba proyeksi dari `costs` dan apartemen; format `CH.fmt.idr`.
- [ ] **Step 3: Donat biaya** — SVG donat bibit/pakan/operasional dengan legenda dan persentase (warna token); grafik FCR dan SR per minggu (SVG garis, garis target FCR 2,0–2,8).
- [ ] **Step 4: Tabel laba per apartemen** — dapat diurutkan (laba `null` terakhir), penanda untung (hijau) / rugi (merah) selain warna (ikon/teks), pencarian kode.
- [ ] **Step 5: Unduh** — tombol Unduh PDF dan Unduh Excel → toast "Laporan diunduh (contoh)".
- [ ] **Step 6: Verifikasi** — total donat = 100%, jumlah biaya = `costs`; label terbaca di tema gelap; konsol bersih; overflow `0`.
- [ ] **Step 7: Simpan checkpoint.**

### Task 6: Menu Catatan

**Files:**
- Create: `design/desktop/css/catatan.css`, `js/catatan.js`

**Interfaces:**
- Consumes: `CH.data.conflicts`, `CH.data.photos`, `CH.data.activity`, `CH.ui.modal.open`, `CH.ui.toast`.
- Produces: `CH.pages.catatan = { render(root) }`; `resolveConflict(id:string, action:'terima'|'gabung'|'tolak', reason?:string):boolean` mengubah status entri di memori; `false` bila `action==='tolak'` tanpa `reason` tidak kosong.

- [ ] **Step 1: Test `resolveConflict` di konsol:** `resolveConflict(id,'terima')===true`; `resolveConflict(id,'tolak')===false`; `resolveConflict(id,'tolak','   ')===false`; `resolveConflict(id,'tolak','duplikat')===true`. Jalankan: gagal; implementasikan; jalankan: lulus.
- [ ] **Step 2: Tab Perlu ditinjau** — kartu entri bentrok (apartemen, pekerja, isi entri, alasan bentrok) dengan tombol Terima, Gabungkan, Tolak (modal meminta alasan; tidak bisa dikirim kosong); entri yang diselesaikan berpindah ke "Selesai" dan lencana hitungan di tab berkurang; keadaan kosong "Semua entri sudah ditinjau".
- [ ] **Step 3: Tab Foto bukti** — galeri petak (placeholder SVG bergaya foto) dengan filter tanggal dan pekerja; klik membuka modal pratinjau dengan metadata (tugas, apartemen, waktu otomatis).
- [ ] **Step 4: Tab Aktivitas** — log kronologis dengan pill status sinkronisasi (tersimpan di perangkat, menunggu terkirim, tersinkron, gagal).
- [ ] **Step 5: Verifikasi** — tab dapat dinavigasi dengan keyboard (panah/Tab), alur tolak tanpa alasan tertahan, hitungan lencana benar; terang/gelap; konsol bersih; overflow `0`.
- [ ] **Step 6: Simpan checkpoint.**

### Task 7: Menu Profil, README, verifikasi akhir

**Files:**
- Create: `design/desktop/css/profil.css`, `js/profil.js`
- Modify: `design/desktop/README.md`, `design/mobile/README.md`

**Interfaces:**
- Consumes: `CH.data.farm`, `CH.data.workers`, `CH.ui.modal.open`, `CH.ui.toast`.
- Produces: `CH.pages.profil = { render(root) }`; `validateThresholds(t:{tempMin:string,tempMax:string,salMin:string,salMax:string,doMin:string}):{ok:boolean,errors:Record<string,string>}` — semua angka, `tempMin<tempMax`, `salMin<salMax`, `doMin>0`.

- [ ] **Step 1: Test `validateThresholds` di konsol:** default (26,32,15,30,4) → `ok===true`; `tempMin='33'` → error; `salMin='abc'` → error; `doMin='0'` → error. Jalankan: gagal; implementasikan; jalankan: lulus.
- [ ] **Step 2: Profil tambak & tabel pekerja** — kartu profil tambak (edit → modal + toast); tabel pekerja (nama, peran, rak tanggung jawab, status) dengan tombol Tambah pekerja (modal), Nonaktifkan (konfirmasi, baris menjadi abu-abu), dan penugasan rak (pilih A–D).
- [ ] **Step 3: Ambang air & SOP** — formulir ambang (memakai `validateThresholds`, galat per kolom) dan jadwal SOP default (pakan 1×/hari, cek air 1×/minggu) dengan tombol Simpan → toast.
- [ ] **Step 4: README** — tulis `desktop/README.md` (cara menjalankan, struktur, menu, data contoh, batasan) dan perbarui `mobile/README.md` (path `design/mobile`, token bersama).
- [ ] **Step 5: Verifikasi akhir** — jalankan snippet overflow dari Task 1 Step 5 (ganti selektor dengan `#view *`) di setiap menu pada 1100, 1280, 1536px terang dan gelap: overflow `0`, `read_console_messages` kosong, tidak ada 404 di jaringan; buka `/mobile/` di 360 dan 820px sekali lagi. Laporkan hasil apa adanya.
- [ ] **Step 6: Simpan checkpoint.**
