# Dashboard Owner Desktop — Spesifikasi Desain Mockup

Tanggal: 2026-11-03 · Sumber: `prd.md` (F-06 s.d. F-13, F-15, F-17, F-18) · Status: menunggu review

## 1. Tujuan & pemahaman

Membuat **mockup interaktif dashboard owner/manajer untuk desktop** sebagai prototipe statis
(HTML/CSS/JS, tanpa framework, tanpa backend) agar tampilan dan alurnya bisa dinilai sebelum
dibangun. Dashboard ini dipisah dari mockup mobile pekerja lapangan, tetapi memakai identitas
visual yang sama.

Kriteria berhasil:
- Kelima menu owner PRD (Beranda, Budidaya, Analitik, Catatan, Profil) dapat dibuka dan terasa utuh.
- Tampilan konsisten dengan mockup mobile (palet, font, peta carapace) dan benar di tema terang & gelap.
- Mockup mobile yang sudah responsif tetap berfungsi setelah folder dipindah.

Di luar cakupan: backend, login, halaman error, notifikasi push, penyimpanan data sungguhan,
dan aplikasi mobile versi owner.

## 2. Struktur folder

```
design/
  index.html            halaman pilihan: tautan ke mobile dan desktop
  shared/tokens.css     warna, font, radius, bayangan, tema terang/gelap
  mobile/               mockup pekerja saat ini (index.html, styles.css tanpa blok token, app.js, README.md)
  desktop/              dashboard owner baru (index.html, styles.css, app.js, README.md)
```

- Mobile dan desktop memuat `../shared/tokens.css`; tidak ada kode lain yang dibagi.
- Folder `design/css/` (pecahan lama yang tidak dimuat) dihapus.
- `.claude/launch.json` menyajikan folder `design`; README mobile dan desktop diperbarui.
- Setelah pemindahan, mobile dicek ulang di 360, 820, dan 1280px (terang & gelap).

## 3. Kerangka desktop

- **Sidebar kiri 240px:** logo, nama tambak (Muara Sari), lima menu, kartu pengguna, sakelar tema.
- **Top bar:** judul halaman, pemilih batch, kolom cari, lonceng notifikasi dengan lencana.
- **Konten:** grid 12 kolom, lebar maksimum ±1440px. Detail muncul sebagai drawer dari kanan.
- **Lebar <1100px:** sidebar menciut menjadi ikon agar tidak rusak di laptop kecil; layout utama
  dirancang untuk ≥1280px.
- **Gaya:** hijau tua dengan aksen oranye, Bricolage Grotesque / Plus Jakarta Sans / JetBrains Mono,
  peta carapace sebagai ciri khas; lebih padat daripada mobile (tabel, grafik, KPI berjajar).
- Font minimum 12px; target klik minimal 36px.

## 4. Isi menu

Data contoh: Muara Sari, Batch B-2026-01, 360 apartemen, hari ke-18 dari 30, selaras dengan mobile
(342/360 terisi, SR 94,2%, siap panen 6).

### 4.1 Beranda (F-07)
- KPI: apartemen terisi 342/360, Survival Rate 94,2%, FCR 2,3 (target 2,0–2,8), siap panen 6 box.
- Peta carapace 4 rak; klik satu titik membuka drawer detail apartemen.
- Peringatan dini (mis. "Oksigen rendah di Rak C-03") dengan tombol Tinjau.
- Kepatuhan tugas hari ini per pekerja (selesai/belum, foto bukti) dan grafik tren bobot mingguan.

### 4.2 Budidaya (F-13, F-15, F-18)
- Daftar batch: status, hari ke-, tombol **Buat batch**.
- Wizard Buat batch: jumlah apartemen (default 360), penomoran/label rak otomatis, masa pembesaran.
- Tabel apartemen: filter rak dan status (terisi, kosong, siap panen, perlu cek); kolom kode, bobot,
  hari ke-, pakan dan cek air terakhir; klik baris membuka drawer.
- **Cetak QR:** pratinjau lembar label per rak, tombol unduh/cetak satu batch.

### 4.3 Analitik (F-06, F-08)
- KPI: HPP per ekor, total biaya, margin, laba proyeksi.
- Rincian biaya (bibit, pakan, operasional) sebagai donat; grafik FCR dan SR per minggu.
- Tabel laba per apartemen yang bisa diurutkan, dengan penanda untung/rugi.
- Tombol Unduh PDF dan Unduh Excel (hanya tampilan; menampilkan toast).

### 4.4 Catatan (F-12, F-17)
- Tab **Perlu ditinjau:** entri bentrok sinkronisasi dengan aksi Terima, Gabungkan, Tolak + alasan.
- Tab **Foto bukti:** galeri per tugas/apartemen dengan filter tanggal dan pekerja.
- Tab **Aktivitas:** log kronologis dengan status sinkronisasi per entri.

### 4.5 Profil (F-09, F-10)
- Profil tambak (nama, lokasi, pemilik).
- Tabel pekerja: tambah, nonaktifkan, tetapkan apartemen/rak tanggung jawab.
- Ambang batas kualitas air (suhu 26–32 °C, salinitas 15–30 ppt, DO ≥ 4 mg/L) dan jadwal SOP default
  (pakan 1× per hari, cek air 1× per minggu).

## 5. Interaksi

Berfungsi: navigasi antarmenu, pemilih batch, drawer, wizard, tab, filter, pengurutan tabel, sakelar
tema. Tombol aksi (simpan, unduh, terima/tolak) hanya menampilkan toast dan tidak menyimpan data.

## 6. Pengujian

Verifikasi manual di browser pada 1100, 1280, dan 1536px, tema terang dan gelap: tidak ada overflow
horizontal, tidak ada konsol error, setiap menu dan drawer/wizard dapat dibuka. Mobile dicek ulang
seperti pada bagian 2.

## 7. Asumsi

- Semua angka dan nama adalah data contoh, bukan data nyata.
- Grafik digambar dengan SVG/CSS inline; tanpa pustaka eksternal selain Google Fonts.
- Folder ini bukan repo git, jadi dokumen ini tidak dikomit.
