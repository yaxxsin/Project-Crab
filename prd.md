# PRD — Project Requirements Document

## 1. Overview

### Produk
**CrabHub** — platform digital terpadu untuk mengelola budidaya kepiting bakau (mud crab) dengan sistem **apartemen crab** — 1 kepiting menempati 1 apartemen — dalam batch berkapasitas ±360 apartemen (bisa kurang atau lebih), tersedia sebagai **aplikasi mobile** untuk pekerja lapangan dan **web dashboard** untuk owner/manajer.

### Masalah yang Diselesaikan
Budidaya kepiting hari ini masih dijalankan dengan pencatatan manual: buku tulis, grup chat, dan ingatan pekerja. Akibatnya:

- **Tugas harian tidak terkontrol** — owner tidak tahu apakah SOP (pemberian pakan, cek air, sortir) benar-benar dikerjakan atau hanya diklaim.
- **Kematian kepiting terlambat diketahui** — penurunan kualitas air baru disadari setelah banyak kepiting mati, sehingga Survival Rate (SR) anjlok.
- **Biaya tidak terlacak** — bibit, pakan, dan operasional tercampur, sehingga owner tidak tahu HPP per ekor maupun apartemen mana yang sebenarnya untung.
- **Data tersebar** — riwayat tebar bibit, bobot mingguan, dan foto kondisi apartemen tidak terpusat, sehingga evaluasi performa hanya berdasarkan perkiraan.

### Tujuan Utama
1. **Standarisasi operasional** — pekerja lapangan mengeksekusi SOP harian dengan bukti foto dan timestamp otomatis.
2. **Mitigasi mortalitas** — menjaga SR ≥ 90% lewat pemantauan suhu, salinitas, dan oksigen terlarut (DO) beserta peringatan dini.
3. **Optimalisasi pertumbuhan & pakan** — memantau tren bobot mingguan dan menjaga FCR pada rentang efisien 2,0–2,8.
4. **Transparansi finansial** — HPP per ekor, rincian biaya, margin, dan laba per apartemen terhitung otomatis dan real-time.

### Nilai bagi Pengguna
> Owner dapat memantau seluruh apartemen — hingga ±360 apartemen dalam satu batch — dari mana saja tanpa harus datang ke lokasi, sementara pekerja lapangan punya daftar tugas yang jelas dan mudah dicentang — kerja lebih rapi, keputusan lebih cepat, dan keuntungan lebih terukur.

### Ruang Lingkup
Mencakup siklus budidaya penuh: tebar bibit → perawatan harian → pemantauan kualitas air & pertumbuhan → panen → analisis biaya dan laba. Di luar cakupan: pembelian bibit/pakan ke pemasok, integrasi marketplace penjualan, dan akuntansi pajak.

---

## 2. Requirements

### 2.1 Persyaratan Fungsional

| Kode | Persyaratan | Keterangan |
|---|---|---|
| F-01 | Pekerja dapat melihat daftar tugas hari ini sesuai jadwal dan apartemen yang menjadi tanggung jawabnya. | Menjadi "kemenangan pertama" produk — fitur pertama yang wajib terasa manfaatnya. |
| F-02 | Tugas hanya bisa ditandai selesai jika bukti foto telah dilampirkan. | Timestamp otomatis tercatat saat pencentangan. |
| F-03 | Setiap apartemen crab memiliki kode QR unik yang dapat dipindai untuk membuka data apartemen terkait. | Dasar pelacakan asal-usul bibit per apartemen (1 kepiting = 1 apartemen). |
| F-04 | Pekerja dapat mencatat suhu, salinitas, dan oksigen terlarut pada pemeriksaan rutin mingguan; sistem memberi saran tindakan bila di luar ambang aman. | Ambang batas dapat diatur owner; jadwal default satu kali per minggu. |
| F-05 | Pekerja dapat mencatat pakan harian (satu kali sehari) **per rak** dan bobot sampel mingguan. | Data menjadi dasar hitung FCR & SR; total pakan rak dibagi rata ke box terisi, sehingga FCR dan biaya pakan per box adalah perkiraan. |
| F-06 | Sistem menghitung FCR, SR, HPP per ekor, rincian biaya, dan laba per apartemen secara otomatis. | Tanpa perhitungan manual oleh owner. |
| F-07 | Owner dapat melihat ringkasan seluruh apartemen aktif (berapa terisi, berapa kosong) per batch, status pembesaran, peringatan dini, dan grafik tren bobot. | Satu layar, tanpa datang ke lokasi. Kapasitas batch default 360 apartemen dan dapat disesuaikan. |
| F-08 | Laporan keuangan dapat diunduh sebagai berkas (PDF/Excel). | Untuk dibagikan atau diarsipkan. |
| F-09 | Sistem mendukung dua peran (Owner/Manajer dan Pekerja Lapangan) dengan menu serta hak akses berbeda. | Owner: Beranda, Budidaya, Analitik, Catatan, Profil. Pekerja: Tugas, Apartemen, Riwayat, Profil. |
| F-10 | Owner dapat menambah, menonaktifkan akun pekerja, dan menentukan apartemen tanggung jawabnya. | Termasuk pengaturan profil pemilik tambak. |
| F-11 | Sistem mengirim pengingat bila tugas belum dikerjakan sesuai jadwal. | Notifikasi push pada mobile. |
| F-12 | Semua foto bukti kerja tersimpan dan dapat dilihat per tugas maupun per apartemen. | Menjadi arsip audit operasional. |
| F-13 | Owner dapat membuat (generate) kode QR unik untuk setiap apartemen crab dan mengunduh atau mencetaknya. | QR dibuat otomatis dari `crab_apartments.code` saat apartemen didaftarkan; satu batch (±360 apartemen) dapat dicetak sekaligus dan dicetak ulang kapan saja. |
| F-14 | Pekerja mencatat kepiting masuk apartemen lewat alur baku: pindai QR box → timbang bobot kepiting → simpan ke sistem → kepiting dimasukkan ke box. | 1 kepiting = 1 apartemen; bobot awal tersimpan sebagai baseline pertumbuhan dan siklus ±30 hari mulai dihitung dari waktu simpan. |
| F-15 | Sistem menjadwalkan pakan satu kali sehari dan cek kualitas air satu kali per minggu, lalu menandai apartemen sebagai siap panen pada hari ke-30 masa pembesaran. | Jadwal dan durasi masa pembesaran dapat diubah owner per batch. |
| F-16 | Pekerja dapat mengerjakan alur inti (pindai QR, timbang & catat bobot masuk, catat pakan, catat cek air, centang tugas, ambil foto bukti) **tanpa koneksi internet**; data tersimpan lokal di perangkat dan tersinkron otomatis saat jaringan tersedia. | Data tugas & daftar apartemen tanggung jawab ikut diunduh agar bisa dibuka offline. ID entri dibuat di perangkat (UUID) agar tidak bentrok saat naik ke server. |
| F-17 | Sistem menampilkan status sinkronisasi per entri (tersimpan di perangkat / menunggu terkirim / sudah tersinkron / gagal) beserta penanganan bentroknya. | Pekerja tidak perlu menginput ulang karena ragu; entri bentrok ditandai untuk ditinjau owner, bukan ditimpa diam-diam. |
| F-18 | Owner dapat membuat batch budidaya beserta apartemen crab di dalamnya: jumlah apartemen yang direncanakan (default 360, bisa kurang/lebih), penomoran & label rak otomatis, Rak Karantina minimal 10% dari total box (mis. 36 dari 360) untuk memisahkan kepiting sakit, serta masa pembesaran per batch. | Prasyarat seluruh alur lain — tanpa batch dan apartemen terdaftar, QR tidak bisa dicetak dan pekerja tidak punya apa pun untuk dipindai atau dicatat. |
| F-20 | Sistem menyediakan tugas SOP harian dan mingguan dengan sub-tugas per rak atau per langkah, serta laporan masalah air di luar jadwal. | Foto wajib hanya untuk filter, cleaning, dan kasih pakan. Rak Karantina ikut dalam sub-tugas per rak. |
| F-19 | Pekerja dapat mencatat pengambilan pakan dari gudang (jenis, jumlah) di aplikasi mobile; stok berkurang otomatis dan tetap bisa dicatat tanpa internet. | Jumlah tidak boleh melebihi stok yang diketahui perangkat; selisih saat sinkron ditandai untuk ditinjau owner (F-17). |

### 2.2 Persyaratan Non-Fungsional

| Aspek | Target |
|---|---|
| **Kemudahan pakai** | Pekerja dapat menyelesaikan satu tugas (buka → foto → centang) dalam ≤ 60 detik; antarmuka berbahasa Indonesia dengan istilah tambak yang familiar. |
| **Kinerja** | Layar daftar tugas dan ringkasan apartemen (hingga 360 kartu apartemen per batch) tampil ≤ 2 detik pada jaringan seluler standar. |
| **Keandalan data** | Setiap entri (air, pakan, bobot, foto) tersimpan permanen dengan jejak siapa & kapan. Tidak ada data yang hilang saat koneksi terputus mendadak. |
| **Ketersediaan offline (offline-first)** | Pencatatan inti di lapangan — pindai QR, timbang & catat bobot masuk, catat pakan, catat cek air, centang tugas, foto bukti — **dapat dilakukan tanpa internet**. Data disimpan lebih dulu di perangkat lalu tersinkron otomatis saat jaringan kembali; aplikasi tetap terbuka dan tidak menampilkan galat jaringan. |
| **Konsistensi sinkronisasi** | Sinkronisasi bersifat idempoten (entri yang terkirim ulang tidak menghasilkan data ganda) dan deterministik: data master (batch, apartemen, penugasan) dimenangkan server, sedangkan catatan lapangan di-merge dan ditandai bila terjadi bentrok. |
| **Keamanan** | Setiap pengguna hanya bisa mengakses data tambak tempat ia terdaftar; foto bukti kerja bersifat privat. |
| **Akurasi perhitungan** | Rumus FCR, SR, dan HPP konsisten dan dapat ditelusuri asal angkanya (auditable). |
| **Biaya operasional** | Berjalan mandiri di satu VPS (self-hosted) memakai Docker Compose; tidak bergantung pada layanan cloud berbayar per-permintaan. |
| **Portabilitas deployment** | Seluruh layanan (web, API, database, storage foto) dapat dijalankan ulang di server mana pun dengan satu berkas `docker-compose.yml` dan backup volume. |
| **Skalabilitas** | Mampu menangani satu batch berisi ±360 apartemen (bisa kurang/lebih, dapat diatur owner), beberapa batch berjalan bersamaan, dan puluhan pengguna per tambak tanpa perubahan arsitektur. |

### 2.3 Indikator Keberhasilan

- ≥ 90% tugas harian tercatat selesai dengan bukti foto dalam sebulan pemakaian.
- Survival Rate tercatat ≥ 90% per siklus; penurunan kualitas air tercatat pada cek mingguan atau < 24 jam setelah dilaporkan pekerja.
- FCR tercatat dalam rentang 2,0–2,8 pada siklus yang dikelola lewat sistem.
- Owner membuka dashboard ≥ 3× per minggu dan laporan keuangan diunduh tiap akhir siklus.

### 2.4 Asumsi & Batasan
- Setiap apartemen crab menampung **tepat satu kepiting**; apartemen yang terisi ditandai saat tebar bibit dan menjadi kosong kembali setelah panen atau kematian.
- Satu batch budidaya berisi **±360 apartemen** sebagai acuan awal; jumlah sebenarnya bisa kurang atau lebih dan ditetapkan owner saat membuat batch.
- **Jaringan seluler di lokasi tambak tidak dapat diandalkan** — karena itu alur inti dirancang **offline-first**: pekerja tetap dapat memindai QR, menimbang, mencatat pakan/air, dan melampirkan foto tanpa sinyal, lalu data tersinkron otomatis saat jaringan kembali (lihat F-16). Jaringan hanya wajib tersedia untuk sinkronisasi, bukan untuk bekerja.
- Ambang batas kualitas air awal: suhu 26–32 °C, salinitas 15–30 ppt, DO ≥ 4 mg/L (dapat diubah owner).
- Satu akun pekerja dapat bertanggung jawab atas lebih dari satu apartemen (biasanya satu blok/rak apartemen).
- **Masa pembesaran ±30 hari per batch** — kepiting menetap di apartemennya sejak ditimbang dan dimasukkan sampai masa panen tiba (dapat disesuaikan owner, mis. 25–35 hari).
- **Rutinitas tetap selama pembesaran** — pemberian pakan **satu kali sehari**, pengecekan kondisi air **satu kali per minggu**, ditambah pencatatan insidental (kematian, kerusakan apartemen).
- **Alur masuk bibit baku** — pindai QR apartemen → timbang bobot kepiting → simpan ke sistem → kepiting dimasukkan ke box apartemen. Tidak ada kepiting yang masuk apartemen tanpa tercatat di sistem.

---

## 3. Core Features

Fitur disusun **per platform** agar urutan pengerjaan jelas: **web dashboard untuk owner dikerjakan lebih dulu (Fase 1 dan Fase 3), aplikasi mobile untuk pekerja menyusul di Fase 2.** Web didahulukan karena menjadi sumber data — batch, apartemen, dan label QR harus sudah ada di sistem sebelum pekerja lapangan bisa memindai atau mencatat apa pun.

### Fase 1 — Web Dashboard: Fondasi Data & Pemantauan Owner

**1. Kelola Batch & Apartemen** *(prioritas tinggi — web)*
Owner mendaftarkan batch budidaya beserta apartemen crab di dalamnya — prasyarat sebelum QR dicetak dan pekerja bisa mencatat apa pun.
- **Buat & Atur Batch** — Membuat batch baru dengan kode, nama, jumlah apartemen yang direncanakan (default 360, bisa kurang atau lebih), dan masa pembesaran (default 30 hari); status batch bergerak dari `planned` → `active` → `completed`.
- **Daftarkan Apartemen per Batch** — Membuat apartemen crab dalam jumlah banyak sekaligus mengikuti pola penomoran otomatis (mis. 360 baris), atau menambah dan menghapus apartemen satu per satu.
- **Atur Rak & Penomoran** — Menentukan label rak/blok dan nomor apartemen agar box mudah ditemukan di lokasi.
- **Aktivasi Batch** — Mengaktifkan batch sehingga jadwal pakan harian dan cek air mingguan terbentuk otomatis untuk seluruh apartemen di dalamnya.

**2. Akun & Peran** *(prioritas tinggi — web)*
Mengatur akun owner dan pekerja agar masing-masing hanya melihat menu dan data yang sesuai.
- **Masuk & Keluar Akun** — Setiap pengguna masuk dengan akunnya sendiri dan keluar dengan aman. Login web dipakai owner pada fase ini; login mobile menyusul di Fase 2 memakai akun yang sama.
- **Atur Peran Pengguna** — Menentukan siapa berperan sebagai owner dan siapa sebagai pekerja lapangan.
- **Kelola Data Pekerja** — Menambah atau menonaktifkan akun pekerja beserta apartemen yang menjadi tanggung jawabnya.
- **Pengaturan Profil** — Mengubah nama, kontak, dan informasi dasar pemilik tambak.

**3. QR Code Generator Apartemen** *(prioritas tinggi — web)*
Owner dapat membuat, mencetak, dan menempelkan kode QR unik untuk setiap apartemen crab.
- **Generate QR per Apartemen** — Setiap apartemen crab otomatis mendapat kode QR unik dari `crab_apartments.code` saat didaftarkan, dan QR dapat dibuat ulang secara manual (mis. apartemen yang baru ditambahkan tanpa kode).
- **Label QR Siap Cetak** — Menghasilkan label berisi QR, nomor apartemen, dan kodenya dalam ukuran siap tempel; dapat diunduh sebagai PNG/PDF atau dicetak langsung.
- **Cetak Massal per Batch** — Membuat sekumpulan label QR untuk satu batch sekaligus (mis. 360 label) atau hanya sebagian apartemen yang dipilih, memakai template label yang sama.
- **Unduh Ulang & Riwayat QR** — Melihat daftar QR yang pernah dibuat dan mengunduhnya kembali bila label lama rusak atau hilang.

**4. Pantau Budidaya** *(prioritas tinggi — web)*
Owner melihat kondisi seluruh apartemen crab dalam satu tampilan ringkas tanpa datang ke lokasi.
- **Ringkasan Apartemen Aktif** — Menampilkan berapa apartemen yang terisi (1 kepiting), berapa yang kosong, dan statusnya per batch; kapasitas acuan ±360 apartemen per batch dengan total apartemen yang bisa kurang atau lebih.
- **Status Pembesaran** — Melihat tahap pertumbuhan kepiting per apartemen — hari ke-N dari masa pembesaran 30 hari — sampai berstatus siap panen.
- **Peringatan Dini** — Memberi tanda bila kualitas air atau tingkat kelangsungan hidup menurun.
- **Tren Bobot Mingguan** — Menampilkan grafik kenaikan bobot agar pertumbuhan mudah dinilai.

### Fase 2 — Aplikasi Mobile Pekerja: Alur Lapangan Harian

**5. Tugas Harian** *(prioritas tinggi — mobile)*
Pekerja melihat dan mencentang daftar tugas SOP hari ini langsung dari layar utama aplikasi.
- **Daftar Tugas Hari Ini** — Satu daftar bersama untuk tim 1–2 orang, dikelompokkan per waktu: mengganti filter, cleaning sisa pakan & drain, cek mortality pagi, prepare pakan, kasih pakan (1× sehari), cek mortality sore, dan closingan. Cek air keseluruhan muncul sebagai tugas mingguan. Sampling air harian tidak dicatat di sistem.
- **Sub-tugas** — Filter, cleaning, kasih pakan, dan cek air mingguan dikerjakan per rak (termasuk Rak Karantina); closingan berisi langkah rapikan area, kunci gudang, dan cek terakhir. Tugas selesai saat semua sub-tugasnya selesai.
- **Ceklis & Waktu Otomatis** — Mencentang tugas dengan penanda waktu agar ketepatan kerja tercatat rapi.
- **Pengingat Tugas** — Memberi notifikasi saat tugas belum dikerjakan agar tidak ada yang terlewat.
- **Riwayat Tugas** — Melihat tugas yang sudah, sedang, dan belum selesai dalam beberapa hari terakhir.

**6. Input Tebar Bibit** *(prioritas tinggi — mobile)*
Mencatat bibit yang dimasukkan ke satu apartemen crab beserta bobot timbangnya.
- **Pindai Kode Apartemen** — Memindai QR pada box apartemen sebagai langkah pertama sebelum data apa pun dicatat.
- **Timbang & Catat Bobot Masuk** — Memasukkan bobot kepiting hasil timbangan saat akan dimasukkan ke apartemen; bobot awal tersimpan sebagai baseline pertumbuhan.
- **Simpan lalu Masukkan ke Box** — Setelah data tersimpan, apartemen berstatus terisi dan siklus masa pembesaran ±30 hari mulai berjalan; kepiting baru dimasukkan ke box.
- **Riwayat Tebar** — Melihat kembali catatan bibit yang pernah ditebar beserta bobot awal dan hasilnya.

**7. Catat Kualitas Air** *(prioritas tinggi — mobile)*
Pekerja mencatat suhu, salinitas, dan oksigen air dengan cepat serta melihat riwayatnya.
- **Input Parameter Air** — Mengisi angka suhu, salinitas, dan oksigen per rak saat pengecekan keseluruhan mingguan.
- **Laporkan Masalah Air** — Sampling harian yang normal tidak dicatat; bila tidak normal, pekerja mengirim laporan (lokasi, masalah, keterangan) yang diteruskan ke owner.
- **Riwayat Pemeriksaan** — Melihat catatan pemeriksaan air sebelumnya sebagai pembanding.
- **Saran Tindakan Darurat** — Menampilkan saran singkat bila angka air di luar batas aman.

**8. Foto Bukti Kerja** *(prioritas tinggi — mobile)*
Setiap tugas disertai foto bukti supaya pekerjaan benar-benar terlihat sudah dikerjakan.
- **Ambil & Unggah Foto** — Mengambil foto langsung dari kamera atau mengunggahnya ke tugas terkait.
- **Wajib Foto Sebelum Selesai** — Mengganti filter, cleaning, dan kasih pakan wajib satu foto per tugas (bukan per rak) sebelum bisa selesai; tugas lain tidak wajib foto.
- **Galeri Bukti Kerja** — Melihat semua foto bukti per tugas dan per apartemen dalam satu tempat.

**9. Pakan & Pertumbuhan** *(prioritas sedang — mobile untuk input; rekap FCR/SR tampil di web pada Fase 3)*
Mencatat pakan harian dan bobot mingguan agar efisiensi pakan serta kelangsungan hidup terhitung otomatis.
- **Ambil Pakan dari Gudang** — Mencatat jenis dan jumlah pakan yang diambil saat prepare pakan; stok berkurang otomatis dan tugas prepare pakan selesai.
- **Catat Pakan Harian** — Mencatat jenis dan total pakan yang diberikan tiap rak, satu kali sehari.
- **Timbang Bobot Mingguan** — Memasukkan hasil penimbangan sampel kepiting setiap minggu.
- **Hitung FCR & SR Otomatis** — Menampilkan efisiensi pakan dan tingkat kelangsungan hidup tanpa hitung manual.

**10. Mode Offline & Sinkronisasi** *(prioritas tinggi — mobile)*
Alur inti di lapangan tetap berjalan tanpa internet, lalu tersinkron otomatis saat jaringan kembali.
- **Unduh Data untuk Offline** — Daftar tugas hari ini, data apartemen tanggung jawab, serta template SOP diunduh ke perangkat ketika pengguna masih online, sehingga aplikasi tetap bisa dibuka di area tanpa sinyal.
- **Input Offline Alur Inti** — Pindai QR, timbang & catat bobot masuk, catat pakan, catat cek air, centang tugas, dan ambil foto bukti tetap dapat disimpan tanpa koneksi; validasi dasar (status apartemen terisi, bobot tidak valid) diperiksa langsung di perangkat.
- **Indikator Status Sinkron** — Setiap entri diberi penanda **tersimpan di perangkat**, **menunggu terkirim**, **sudah tersinkron**, atau **gagal** agar pekerja tidak menginput dua kali.
- **Sinkron Otomatis & Idempoten** — Begitu jaringan tersedia, entri terkirim berurutan (scan masuk, pakan, air, foto) memakai ID buatan perangkat; pengiriman ulang tidak menghasilkan data ganda.
- **Penanganan Bentrok** — Data master (batch, apartemen, penugasan) dimenangkan server; entri lapangan yang bentrok (mis. apartemen sudah terisi saat sinkron) ditandai untuk ditinjau owner, bukan ditimpa diam-diam.

### Fase 3 — Web Dashboard: Analitik & Keuangan

**11. Analitik & Keuangan** *(prioritas sedang — web)*
Owner melihat biaya, harga pokok per ekor, dan laba tiap apartemen secara otomatis.
- **HPP per Ekor** — Menghitung biaya produksi untuk setiap kepiting yang dihasilkan.
- **Rincian Biaya** — Membagi pengeluaran ke bibit, pakan, dan operasional agar jelas sumbernya.
- **Laba per Apartemen** — Menampilkan untung atau rugi untuk setiap apartemen, serta rekap per batch.
- **Unduh Laporan** — Menyimpan laporan keuangan dalam bentuk berkas untuk dibagikan atau diarsipkan.

## 4. User Flow

### 4.1 Alur Pekerja Lapangan (Mobile)

1. **Masuk akun** — Pekerja login; sistem langsung membuka tab **Tugas**. *(Fase 2)*
2. **Lihat tugas hari ini** — Daftar tugas muncul lengkap dengan nomor apartemen, jenis pekerjaan, dan tenggat waktunya. *(Fase 2)*
3. **Buka apartemen** — Pilih tugas, atau pindai **QR apartemen** untuk memastikan pekerja berada di apartemen yang benar. *(Fase 2)*
4. **Catat kondisi air** (bila tugas mencakup cek air) — Isi suhu, salinitas, dan oksigen; bila angka di luar ambang aman, muncul **saran tindakan darurat**. *(Fase 2)*
5. **Catat pakan** (bila tugas mencakup pemberian pakan) — Pilih jenis pakan dan masukkan jumlah yang diberikan. *(Fase 2)*
6. **Ambil foto bukti** — Foto langsung dari kamera lalu unggah; tombol **Selesai** baru aktif setelah foto terlampir. *(Fase 2)*
7. **Centang selesai** — Sistem mencatat waktu penyelesaian otomatis dan mengirim pembaruan ke dashboard owner. *(Fase 2)*
8. **Bila tugas terlewat** — Notifikasi pengingat dikirim; pekerja dapat membuka tugas tersebut dari notifikasi. *(Fase 2)*
9. **Cek riwayat** — Buka tab **Riwayat** untuk melihat tugas beberapa hari terakhir dan riwayat pemeriksaan air. *(Fase 2)*

> Seluruh alur pekerja berada di **Fase 2 (mobile)** dan **berjalan tanpa internet** — lihat 4.6.

### 4.2 Alur Owner / Manajer Tambak (Web Dashboard, Fase 1 & 3)

1. **Masuk akun** — Owner login dan diarahkan ke **Beranda** ringkasan tambak. *(Fase 1)*
2. **Daftarkan batch & apartemen** — Buat batch (mis. 360 apartemen, bisa disesuaikan), lalu buat apartemen di dalamnya beserta nomor dan label raknya. *(Fase 1)*
3. **Cetak QR apartemen** — Generate dan cetak label QR untuk seluruh apartemen batch sekaligus (mis. 360 label), lalu tempel di masing-masing box. *(Fase 1)*
4. **Daftarkan pekerja** — Buat akun pekerja dan tetapkan apartemen tanggung jawabnya. *(Fase 1)*
5. **Catat bibit masuk per apartemen** — Pindai QR box apartemen, timbang kepiting, simpan ke sistem, baru masukkan kepiting ke box; apartemen berubah menjadi terisi dan masa pembesaran ±30 hari mulai berjalan. *(Fase 2 — dikerjakan pekerja di mobile; owner memantau hasilnya)*
6. **Pantau harian** — Di tab **Budidaya**, owner melihat ringkasan apartemen aktif (terisi vs kosong per batch), status pembesaran, tren bobot mingguan, dan **peringatan dini** bila kualitas air atau SR menurun. *(Fase 1)*
7. **Tinjau bukti kerja** — Buka galeri bukti kerja untuk memastikan tugas benar-benar dikerjakan, lengkap dengan waktu pengerjaan. *(Fase 2)*
8. **Evaluasi performa** — Lihat FCR dan SR otomatis per apartemen setelah data pakan dan bobot mingguan terkumpul. *(Fase 3)*
9. **Analisis keuangan** — Di tab **Analitik**, owner melihat HPP per ekor, rincian biaya (bibit/pakan/operasional), dan laba per apartemen. *(Fase 3)*
10. **Unduh laporan** — Ekspor laporan keuangan ke berkas untuk dibagikan atau diarsipkan akhir siklus. *(Fase 3)*
11. **Kelola akun** — Di tab **Profil**, owner memperbarui profil tambak serta menonaktifkan pekerja yang sudah tidak bertugas. *(Fase 1)*

### 4.3 Alur Masuk Bibit ke Apartemen (Scan → Timbang → Simpan → Masuk Box)

Alur baku yang wajib diikuti pekerja untuk setiap ekor kepiting — dikerjakan di mobile pekerja dan tetap berjalan offline *(Fase 2)*:

1. **Pindai QR box** — Pekerja membuka menu **Scan Bibit**, memindai QR yang tertempel di box apartemen; sistem membuka data apartemen dan memastikan statusnya **kosong** (bila sudah terisi, penyimpanan ditolak).
2. **Timbang kepiting** — Kepiting diletakkan di timbangan; bobot per ekor dimasukkan ke aplikasi (atau dibaca otomatis bila timbangan digital terhubung).
3. **Simpan ke sistem** — Pekerja menekan **Simpan**; sistem mencatat bobot awal, waktu, pencatat, apartemen, dan batch. Status apartemen berubah menjadi **terisi** dan `expected_harvest_date` dihitung otomatis = tanggal simpan + 30 hari.
4. **Masukkan ke box** — Kepiting baru dimasukkan ke box apartemen setelah data tersimpan, sehingga setiap kepiting yang ada di box pasti punya catatan di sistem.
5. **Ulangi sampai satu batch penuh** — Langkah 1–4 diulang untuk setiap apartemen, biasanya ±360 apartemen per batch (bisa kurang atau lebih).
6. **Penanganan gagal** — Bila QR tidak terbaca, bobot tidak valid, atau apartemen sudah terisi, sistem menolak penyimpanan dan menampilkan pesan agar diulang; tidak boleh ada apartemen tercatat ganda.

### 4.4 Rutinitas Selama Masa Pembesaran (±30 Hari)

Seluruh rutinitas di bawah dikerjakan pekerja lewat aplikasi mobile *(Fase 2)*:

- **Harian — SOP** — Mengganti filter, cleaning sisa pakan & drain, cek mortality pagi dan sore, prepare pakan, kasih pakan satu kali sehari per rak, dan closingan. Sampling air harian dikerjakan di luar sistem dan hanya dilaporkan bila tidak normal.
- **Mingguan — cek kondisi air satu kali per minggu** — Pekerja mencatat suhu, salinitas, DO (dan pH bila ada); bila di luar ambang, muncul saran tindakan darurat dan notifikasi ke owner.
- **Insidental — kematian atau kerusakan box** — Pekerja mencatat kepiting mati/box rusak; apartemen kembali berstatus kosong dan sisa masa pembesaran batch tetap berjalan.
- **Setiap minggu — timbang sampel bobot** — Sampel kepiting ditimbang agar tren bobot, FCR, dan SR terisi.
- **Hari ke-30 — penanda siap panen** — Sistem otomatis menandai apartemen yang mencapai hari ke-30 sebagai **siap panen** dan menampilkannya di Beranda owner.

### 4.5 Alur Panen (Ringkas)
Pada atau menjelang hari ke-30, owner/pekerja memindai QR box → apartemen ditandai siap panen → memasukkan hasil panen (jumlah ekor & total bobot) → sistem menutup siklus apartemen tersebut, menghitung HPP final per ekor dan laba apartemen → apartemen kembali kosong dan siap dipakai batch berikutnya, laporan dapat diunduh. *(Input panen: Fase 2 di mobile; perhitungan HPP final & laba: Fase 3 di web)*

### 4.6 Alur Kerja Tanpa Internet (Offline-First)

1. **Sebelum ke lokasi (masih online)** — Pekerja membuka aplikasi; daftar tugas hari ini, data apartemen tanggung jawabnya, dan pengaturan SOP ikut diunduh ke perangkat.
2. **Di lokasi tanpa sinyal** — Pekerja memindai QR apartemen dan mengerjakan tugas seperti biasa; setiap entri langsung **tersimpan di perangkat** dan diberi penanda "menunggu terkirim". Tidak ada layar galat jaringan dan tidak ada input yang tertahan.
3. **Validasi lokal** — Sistem memeriksa di perangkat: apartemen sudah terisi, bobot tidak valid, atau tugas sudah dicentang. Aturan inti tetap ditegakkan walau offline.
4. **Foto bukti** — Foto disimpan lokal beserta antrean unggahnya; tombol **Selesai** tetap aktif karena kelengkapan foto dinilai dari berkas lokal.
5. **Kembali ke area bersinyal** — Aplikasi mendeteksi koneksi lalu mengirim antrean berurutan (tebar masuk → pakan → air → foto) memakai ID buatan perangkat.
6. **Hasil sinkronisasi** — Entri berubah menjadi "sudah tersinkron" dan dashboard owner ikut terbaru. Bila ada bentrok (mis. apartemen sudah terisi oleh perangkat lain), entri ditandai **perlu ditinjau** dan owner mendapat notifikasi, bukan ditimpa diam-diam.
7. **Bila sinkron gagal** — Entri tetap tersimpan di perangkat dan dicoba lagi; kegagalan berulang ditampilkan ke pekerja dengan penyebab yang bisa ditindaklanjuti. *(Fase 2)*

---

## 5. Architecture

### 5.1 Gambaran Sistem
CrabHub memakai arsitektur **client–server terpusat**: satu API dan satu database melayani aplikasi mobile pekerja dan web dashboard owner. Semua perhitungan bisnis (FCR, SR, HPP, laba) dilakukan di server agar angka selalu konsisten di kedua kanal. Foto bukti kerja disimpan di object storage, bukan di database, dan hanya disimpan tautannya.

```mermaid
flowchart TB
    subgraph Klien
        A["Aplikasi Mobile (Pekerja Lapangan)<br/>Tugas · Apartemen · Riwayat · Profil<br/>+ Penyimpanan Lokal & Outbox Sinkronisasi"]
        B["Web Dashboard & Mobile (Owner/Manajer)<br/>Beranda · Budidaya · Analitik · Catatan · Profil"]
    end

    A -->|HTTPS + Token Sesi| C["API Layer<br/>Autentikasi & Otorisasi Peran"]
    B -->|HTTPS + Token Sesi| C

    C --> D["Logika Bisnis<br/>SOP & Jadwal Tugas · Validasi Foto Wajib<br/>Perhitungan FCR · SR · HPP · Laba"]
    D --> E[("Database<br/>Tambak, Batch, Apartemen, Siklus, Log")]
    D --> F["Object Storage<br/>Foto Bukti Kerja"]
    D --> G["Layanan Notifikasi<br/>Pengingat Tugas & Peringatan Dini"]
    G --> A
    G --> B
    D --> H["Modul Laporan<br/>Ekspor PDF / Excel"]
    E -.-> D
```

### 5.2 Alur Eksekusi Tugas Harian (Sequence)

```mermaid
sequenceDiagram
    autonumber
    participant P as Pekerja Lapangan
    participant M as Aplikasi Mobile
    participant API as API Server
    participant DB as Database
    participant S as Object Storage
    participant O as Dashboard Owner

    P->>M: Buka menu Tugas
    M->>API: Minta daftar tugas hari ini
    API->>DB: Ambil tugas sesuai jadwal & apartemen
    DB-->>API: Daftar tugas + status
    API-->>M: Tampilkan checklist

    P->>M: Pindai QR apartemen (opsional)
    M->>API: Verifikasi kode apartemen
    API-->>M: Data apartemen terbuka

    P->>M: Ambil foto bukti kerja
    M->>API: Minta izin unggah
    API->>S: Simpan foto
    S-->>API: URL foto
    API->>DB: Catat lampiran foto pada tugas
    API-->>M: Foto tersimpan

    P->>M: Centang "Selesai"
    M->>API: Kirim status selesai
    API->>API: Validasi: foto wajib ada
    API->>DB: Simpan status + timestamp + pencatat
    API-->>M: Konfirmasi berhasil
    API-->>O: Perbarui status apartemen & progres SOP
```

### 5.3 Prinsip Arsitektur

- **Satu sumber kebenaran** — semua data operasional dan keuangan tersimpan di satu database; dashboard dan mobile membaca data yang sama.
- **Kontrol akses berbasis peran & tambak** — setiap permintaan API diperiksa: peran apa dan tambak mana yang boleh diakses.
- **Perhitungan terpusat** — FCR, SR, HPP, dan laba dihitung di server, bukan di aplikasi, agar tidak ada selisih angka.
- **Bukti kerja tidak bisa dilewati** — validasi "foto wajib" ditegakkan di server, bukan hanya di tampilan.
- **Unggah foto tahan jaringan lemah** — foto masuk antrean unggah dan dikaitkan ke tugas setelah berhasil terkirim.
- **Offline-first di sisi klien** — aplikasi mobile menyimpan data inti (tugas, apartemen tanggung jawab, SOP) di penyimpanan lokal dan menulis semua entri lapangan ke **outbox lokal** lebih dulu. Server adalah tujuan sinkronisasi, bukan syarat untuk mulai bekerja; pengiriman ulang bersifat idempoten dengan ID buatan perangkat (UUID v7).
- **Peringatan otomatis** — pengecekan ambang batas kualitas air dan SR berjalan berkala, memicu notifikasi dan penanda di dashboard.

---

## 6. Database Schema

### 6.1 Daftar Tabel

**1. `farms` — Tambak**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas tambak |
| name | text | Nama tambak |
| owner_id | uuid (FK → users) | Pemilik tambak |
| address | text | Lokasi tambak |
| water_thresholds | json | Ambang batas suhu/salinitas/DO yang diatur owner |
| created_at | timestamp | Waktu pendaftaran |

**2. `users` — Akun Pengguna**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas pengguna |
| name | text | Nama lengkap |
| email | text (unik) | Untuk login |
| phone | text | Kontak (WhatsApp/telepon) |
| password_hash | text | Kredensial (dikelola Better Auth) |
| is_active | boolean | Status aktif/nonaktif akun |
| created_at | timestamp | Waktu pendaftaran |

**3. `farm_members` — Keanggotaan & Peran**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas keanggotaan |
| farm_id | uuid (FK) | Tambak tempat ia terdaftar |
| user_id | uuid (FK) | Pengguna terkait |
| role | enum(`owner`,`manager`,`worker`) | Peran untuk RBAC & navigasi |
| is_active | boolean | Bisa dinonaktifkan tanpa menghapus data |
| joined_at | timestamp | Mulai bertugas |

**4. `batches` — Batch Budidaya**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas batch |
| farm_id | uuid (FK) | Tambak induk |
| code | text (unik) | Kode batch untuk rujukan cepat (mis. `B-2026-01`) |
| name | text | Nama batch (mis. "Batch Januari 2026") |
| apartment_target | integer | Jumlah apartemen yang direncanakan (default 360, bisa kurang/lebih) |
| apartment_count | integer | Jumlah apartemen yang benar-benar dibuat/dialokasikan |
| duration_days | integer | Masa pembesaran batch dalam hari (default 30) |
| status | enum(`planned`,`active`,`completed`) | Kondisi batch |
| started_at | date | Tanggal batch dimulai (bibit pertama masuk) |
| closed_at | date | Tanggal batch ditutup |
| created_at | timestamp | Waktu pendaftaran |

**5. `crab_apartments` — Apartemen Crab (Box)**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas apartemen |
| farm_id | uuid (FK) | Tambak induk |
| batch_id | uuid (FK → batches) | Batch tempat apartemen dialokasikan |
| code | text (unik) | Kode apartemen, menjadi isi QR (mis. `AP-0360`) |
| number | text | Nomor/label apartemen yang tertempel di box |
| rack_label | text | Label rak/blok untuk memudahkan pencarian |
| is_quarantine | boolean | Box Rak Karantina untuk memisahkan kepiting sakit; minimal 10% dari total box per batch dan tidak dipakai untuk tebar bibit |
| capacity | integer | Selalu `1` — 1 kepiting per apartemen, dipakai untuk validasi |
| status | enum(`empty`,`occupied`,`ready_harvest`,`harvested`) | Status apartemen |
| current_cycle_id | uuid (FK → culture_cycles, null) | Siklus aktif di apartemen ini |
| created_at | timestamp | Waktu pendaftaran |

**6. `apartment_assignments` — Tanggung Jawab Apartemen**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas penugasan |
| apartment_id | uuid (FK) | Apartemen yang ditugaskan |
| user_id | uuid (FK) | Pekerja penanggung jawab |
| assigned_at | timestamp | Waktu penugasan |
| ended_at | timestamp | Waktu selesai (null bila masih aktif) |

**7. `culture_cycles` — Siklus Budidaya**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas siklus |
| apartment_id | uuid (FK) | Apartemen tempat siklus berjalan |
| batch_id | uuid (FK → batches) | Batch asal apartemen, untuk rekap per batch |
| start_date | date | Awal siklus (waktu bibit disimpan masuk apartemen) |
| end_date | date | Akhir siklus (panen) |
| seed_count | integer | Jumlah kepiting (selalu 1 per apartemen) |
| status | enum(`active`,`completed`,`cancelled`) | Kondisi siklus |
| duration_days | integer | Masa pembesaran dalam hari (default 30), dihitung dari `start_date` |
| expected_harvest_date | date | Perkiraan panen (= `start_date` + `duration_days`) |
| notes | text | Catatan tambahan |

**8. `stockings` — Riwayat Bibit Masuk per Apartemen**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas pencatatan tebar |
| cycle_id | uuid (FK) | Siklus terkait |
| apartment_id | uuid (FK) | Apartemen tujuan |
| seed_count | integer | Jumlah kepiting masuk (selalu 1 per apartemen) |
| initial_weight_g | numeric | Bobot kepiting hasil timbangan sebelum masuk box — baseline pertumbuhan |
| weighed_at | timestamp | Waktu penimbangan & penyimpanan data |
| seed_size | text | Grade bibit: FI (Full isi), BS (Barang Sortir), STI (Setengah isi) |
| seed_source | text | Asal bibit |
| stocking_date | date | Tanggal tebar |
| qr_scanned | boolean | Penanda tebar via QR |
| recorded_by | uuid (FK → users) | Pencatat |

**9. `task_templates` — Acuan SOP**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas template |
| farm_id | uuid (FK) | Tambak pemilik SOP |
| title | text | Nama tugas (mis. "Cek kualitas air pagi") |
| description | text | Instruksi singkat |
| frequency | enum(`daily`,`weekly`,`monthly`,`once`) | Frekuensi tugas |
| due_time | time | Tenggat harian |
| requires_photo | boolean | Foto wajib sebelum selesai |
| category | enum(`feeding`,`feed_prep`,`water_check`,`filter`,`cleaning`,`mortality_check`,`closing`,`harvest`,`other`) | Jenis pekerjaan |
| subtask_scope | enum(`none`,`per_rack`,`checklist`) | Cara tugas dipecah menjadi sub-tugas |
| checklist_items | jsonb | Daftar langkah bila `subtask_scope = checklist` (mis. closingan) |
| is_active | boolean | Bisa diaktifkan/dimatikan |

**10. `tasks` — Tugas Terjadwal**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas tugas |
| template_id | uuid (FK) | Acuan SOP |
| cycle_id | uuid (FK) | Siklus terkait |
| batch_id | uuid (FK → batches) | Batch terkait; tugas SOP berlaku untuk satu batch, bukan per apartemen |
| completed_subtasks | jsonb | Rak atau langkah yang sudah selesai |
| assigned_to | uuid (FK → users, null) | Opsional; default daftar bersama, siapa pun bisa mengerjakan |
| due_date | date | Tanggal jatuh tempo |
| due_time | time | Jam jatuh tempo |
| status | enum(`pending`,`in_progress`,`done`,`missed`) | Status pengerjaan |
| completed_at | timestamp | Waktu otomatis saat dicentang selesai |
| completed_by | uuid (FK → users) | Pekerja yang menyelesaikan |
| notes | text | Catatan pekerja |

**11. `task_photos` — Foto Bukti Kerja**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas foto |
| task_id | uuid (FK) | Tugas yang dibuktikan |
| file_url | text | Tautan ke object storage |
| uploaded_by | uuid (FK → users) | Pengunggah |
| uploaded_at | timestamp | Waktu unggah |
| caption | text | Keterangan opsional |

**12. `water_quality_logs` — Catatan Kualitas Air**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas pencatatan |
| cycle_id | uuid (FK) | Siklus terkait |
| rack_label | text | Rak yang diperiksa |
| temperature_c | numeric | Suhu air (°C) |
| salinity_ppt | numeric | Salinitas (ppt) |
| dissolved_oxygen | numeric | Oksigen terlarut (mg/L) |
| ph | numeric | Derajat keasaman (opsional) |
| is_out_of_range | boolean | Penanda di luar ambang aman |
| action_advice | text | Saran tindakan darurat yang ditampilkan |
| recorded_by | uuid (FK → users) | Pencatat |
| recorded_at | timestamp | Waktu pemeriksaan |

**12a. `water_reports` — Laporan Masalah Air**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas laporan, dibuat di perangkat |
| batch_id | uuid (FK → batches) | Batch terkait |
| rack_label | text | Lokasi masalah |
| issue | text | Jenis masalah |
| note | text | Keterangan pekerja |
| reported_by | uuid (FK → users) | Pelapor |
| reported_at | timestamp | Waktu laporan |

**13. `feeding_logs` — Catatan Pakan Harian**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas pencatatan |
| cycle_id | uuid (FK) | Siklus terkait |
| rack_label | text | Rak yang diberi pakan |
| feed_type | text | Jenis pakan |
| quantity_kg | numeric | Total pakan rak (kg), dibagi rata ke box terisi untuk perkiraan per box |
| fed_at | timestamp | Waktu pemberian |
| recorded_by | uuid (FK → users) | Pencatat |

**13a. `feed_withdrawals` — Pengambilan Pakan dari Gudang**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas pengambilan, dibuat di perangkat |
| batch_id | uuid (FK → batches) | Batch terkait |
| feed_type | text | Jenis pakan |
| quantity_kg | numeric | Jumlah diambil (kg), memotong stok |
| taken_at | timestamp | Waktu pengambilan |
| recorded_by | uuid (FK → users) | Pengambil |

**14. `weight_samples` — Timbang Bobot Mingguan**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas sampel |
| cycle_id | uuid (FK) | Siklus terkait |
| apartment_id | uuid (FK) | Apartemen terkait |
| sample_date | date | Tanggal penimbangan |
| sample_count | integer | Jumlah ekor yang ditimbang |
| avg_weight_g | numeric | Rata-rata bobot (gram) |
| min_weight_g / max_weight_g | numeric | Rentang bobot |
| recorded_by | uuid (FK → users) | Pencatat |

**15. `mortality_logs` — Catatan Kematian**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas catatan |
| cycle_id | uuid (FK) | Siklus terkait |
| apartment_id | uuid (FK) | Apartemen terkait |
| count | integer | Jumlah kepiting mati |
| cause | text | Dugaan penyebab |
| event_date | date | Tanggal kejadian |
| recorded_by | uuid (FK → users) | Pencatat |

**16. `harvests` — Hasil Panen**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas panen |
| cycle_id | uuid (FK) | Siklus yang ditutup |
| apartment_id | uuid (FK) | Apartemen yang dipanen |
| harvest_date | date | Tanggal panen |
| total_count | integer | Jumlah ekor dipanen |
| total_weight_kg | numeric | Total bobot (kg) |
| grade_fi_count / grade_bs_count / grade_sti_count | integer | Jumlah per grade: FI (Full isi), BS (Barang Sortir), STI (Setengah isi) |
| price_per_kg | numeric | Harga jual per kg |
| revenue | numeric | Total pendapatan |
| recorded_by | uuid (FK → users) | Pencatat |

**17. `expenses` — Pengeluaran**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas pengeluaran |
| farm_id | uuid (FK) | Tambak terkait |
| cycle_id | uuid (FK, opsional) | Siklus terkait (null untuk biaya umum) |
| apartment_id | uuid (FK, opsional) | Apartemen terkait |
| category | enum(`seed`,`feed`,`operational`,`other`) | Sumber biaya untuk rincian |
| amount | numeric | Nominal biaya |
| expense_date | date | Tanggal transaksi |
| description | text | Keterangan |
| receipt_url | text | Tautan bukti/nota (opsional) |

**18. `notifications` — Notifikasi**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas notifikasi |
| user_id | uuid (FK) | Penerima |
| type | enum(`task_reminder`,`water_alert`,`sr_alert`,`system`) | Jenis peringatan |
| message | text | Isi pesan |
| related_id | uuid | Tautan ke tugas/apartemen/log terkait |
| is_read | boolean | Status sudah dibaca |
| created_at | timestamp | Waktu dikirim |

**19. `report_exports` — Riwayat Unduhan Laporan**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas ekspor |
| farm_id | uuid (FK) | Tambak terkait |
| period_start / period_end | date | Rentang laporan |
| format | enum(`pdf`,`excel`) | Jenis berkas |
| file_url | text | Tautan berkas |
| requested_by | uuid (FK → users) | Peminta |
| created_at | timestamp | Waktu dibuat |

**20. `apartment_qr_labels` — Riwayat Label QR Apartemen**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | Identitas riwayat cetak |
| apartment_id | uuid (FK) | Apartemen yang labelnya dibuat |
| farm_id | uuid (FK) | Tambak terkait (untuk cetak massal) |
| qr_payload | text | Isi QR yang dicetak (mis. tautan `/a/{code}`) |
| format | enum(`png`,`pdf`) | Jenis berkas label |
| batch_id | uuid (FK → batches) | Penanda bila dibuat dalam satu cetak massal per batch |
| generated_by | uuid (FK → users) | Pembuat label |
| generated_at | timestamp | Waktu pembuatan |

**21. `sync_outbox` — Antrean & Log Sinkronisasi Offline**
| Field | Tipe | Kegunaan |
|---|---|---|
| id | uuid (PK) | ID entri buatan perangkat (UUID v7) — dipakai sebagai kunci idempoten saat dikirim ulang |
| farm_id | uuid (FK) | Tambak terkait |
| user_id | uuid (FK → users) | Pekerja pemilik entri |
| device_id | text | Penanda perangkat asal, untuk menelusuri sumber entri offline |
| entity | enum(`stocking`,`feeding_log`,`water_log`,`task`,`photo`,`weight_sample`,`mortality`,`harvest`) | Jenis data yang disinkronkan |
| entity_id | uuid | ID record tujuan di tabel aslinya |
| payload | json | Isi entri apa adanya saat dicatat di perangkat (untuk audit & pemulihan) |
| captured_at | timestamp | Waktu kejadian sebenarnya di lapangan (bukan waktu unggah) |
| sync_status | enum(`pending`,`synced`,`conflict`,`failed`) | Status sinkronisasi entri |
| conflict_reason | text | Alasan bentrok (mis. apartemen sudah terisi, tugas sudah dicentang) |
| synced_at | timestamp | Waktu berhasil tersinkron ke server |

### 6.2 Diagram Relasi (ER)

```mermaid
erDiagram
    FARMS ||--o{ USERS : "dimiliki"
    FARMS ||--o{ FARM_MEMBERS : "berisi"
    USERS ||--o{ FARM_MEMBERS : "terdaftar"
    FARMS ||--o{ BATCHES : "memiliki"
    BATCHES ||--o{ CRAB_APARTMENTS : "berisi"
    CRAB_APARTMENTS ||--o{ APARTMENT_ASSIGNMENTS : "ditugaskan"
    USERS ||--o{ APARTMENT_ASSIGNMENTS : "bertanggung jawab"
    USERS ||--o{ SYNC_OUTBOX : "mengirim entri offline"
    FARMS ||--o{ SYNC_OUTBOX : "mencatat sinkronisasi"
    CRAB_APARTMENTS ||--o{ CULTURE_CYCLES : "menjalankan"
    CULTURE_CYCLES ||--o{ STOCKINGS : "mencatat"
    CULTURE_CYCLES ||--o{ TASKS : "menghasilkan"
    TASK_TEMPLATES ||--o{ TASKS : "acuan"
    TASKS ||--o{ TASK_PHOTOS : "bukti"
    CULTURE_CYCLES ||--o{ WATER_QUALITY_LOGS : "pemantauan"
    CULTURE_CYCLES ||--o{ FEEDING_LOGS : "pakan"
    CULTURE_CYCLES ||--o{ WEIGHT_SAMPLES : "sampel"
    CULTURE_CYCLES ||--o{ MORTALITY_LOGS : "kematian"
    CULTURE_CYCLES ||--o{ HARVESTS : "panen"
    CULTURE_CYCLES ||--o{ EXPENSES : "biaya"
    FARMS ||--o{ EXPENSES : "mengeluarkan"
    FARMS ||--o{ REPORT_EXPORTS : "mengekspor"
    CRAB_APARTMENTS ||--o{ APARTMENT_QR_LABELS : "label QR"
    FARMS ||--o{ APARTMENT_QR_LABELS : "mencetak"
    USERS ||--o{ NOTIFICATIONS : "menerima"

    FARMS {
        uuid id PK
        text name
        uuid owner_id FK
        json water_thresholds
    }
    USERS {
        uuid id PK
        text name
        text email
        text phone
        boolean is_active
    }
    FARM_MEMBERS {
        uuid id PK
        uuid farm_id FK
        uuid user_id FK
        enum role
        boolean is_active
    }
    BATCHES {
        uuid id PK
        uuid farm_id FK
        text code
        integer apartment_target
        integer duration_days
        enum status
    }
    CRAB_APARTMENTS {
        uuid id PK
        uuid farm_id FK
        uuid batch_id FK
        text code
        text number
        enum status
    }
    APARTMENT_ASSIGNMENTS {
        uuid id PK
        uuid apartment_id FK
        uuid user_id FK
        timestamp assigned_at
    }
    CULTURE_CYCLES {
        uuid id PK
        uuid apartment_id FK
        uuid batch_id FK
        date start_date
        date end_date
        integer seed_count
        enum status
    }
    STOCKINGS {
        uuid id PK
        uuid cycle_id FK
        uuid apartment_id FK
        integer seed_count
        date stocking_date
        boolean qr_scanned
    }
    TASK_TEMPLATES {
        uuid id PK
        text title
        enum frequency
        time due_time
        boolean requires_photo
    }
    TASKS {
        uuid id PK
        uuid template_id FK
        uuid cycle_id FK
        uuid assigned_to FK
        enum status
        timestamp completed_at
    }
    TASK_PHOTOS {
        uuid id PK
        uuid task_id FK
        text file_url
        timestamp uploaded_at
    }
    WATER_QUALITY_LOGS {
        uuid id PK
        uuid cycle_id FK
        numeric temperature_c
        numeric salinity_ppt
        numeric dissolved_oxygen
        boolean is_out_of_range
        timestamp recorded_at
    }
    FEEDING_LOGS {
        uuid id PK
        uuid cycle_id FK
        text feed_type
        numeric quantity_kg
        timestamp fed_at
    }
    WEIGHT_SAMPLES {
        uuid id PK
        uuid cycle_id FK
        date sample_date
        numeric avg_weight_g
    }
    MORTALITY_LOGS {
        uuid id PK
        uuid cycle_id FK
        integer count
        date event_date
    }
    HARVESTS {
        uuid id PK
        uuid cycle_id FK
        date harvest_date
        numeric total_weight_kg
        numeric revenue
    }
    EXPENSES {
        uuid id PK
        uuid farm_id FK
        uuid cycle_id FK
        enum category
        numeric amount
    }
    NOTIFICATIONS {
        uuid id PK
        uuid user_id FK
        enum type
        text message
        boolean is_read
    }
    REPORT_EXPORTS {
        uuid id PK
        uuid farm_id FK
        enum format
        text file_url
    }
    APARTMENT_QR_LABELS {
        uuid id PK
        uuid apartment_id FK
        uuid farm_id FK
        text qr_payload
        enum format
        uuid batch_id
    }
    SYNC_OUTBOX {
        uuid id PK
        uuid user_id FK
        text device_id
        enum entity
        uuid entity_id
        timestamp captured_at
        enum sync_status
    }
```

### 6.3 Catatan Data
- **FCR** dihitung dari total pakan (Σ `feeding_logs.quantity_kg`) dibagi pertambahan bobot biomassa selama siklus.
- **SR** dihitung dari `seed_count` dikurangi total `mortality_logs.count` dibagi `seed_count`.
- **HPP per ekor** = (Σ `expenses` kategori bibit + pakan + operasional untuk siklus tersebut) ÷ `harvests.total_count`.
- **Laba per apartemen** = `harvests.revenue` − Σ `expenses` terkait siklus/apartemen.
- Angka ringkasan (FCR, SR, HPP, laba) dapat disimpan sebagai nilai terhitung/cache agar dashboard tetap cepat tanpa menghitung ulang seluruh riwayat setiap kali dibuka.
- **Siklus per apartemen** — `stockings` menjadi catatan masuknya satu kepiting ke satu apartemen: `initial_weight_g` dicatat saat scan + timbang, `culture_cycles.start_date` memakai waktu simpan, dan `expected_harvest_date` = `start_date` + `duration_days` (default **30 hari**). Satu apartemen hanya boleh punya satu siklus `active` pada satu waktu.
- **Jadwal rutin default** — pakan **1× per hari** (tugas `daily`, kategori `feeding`) dan cek kualitas air **1× per minggu** (tugas `weekly`, kategori `water_check`). Keduanya dibuat otomatis per batch saat batch diaktifkan; owner dapat mengubah jam dan frekuensinya di SOP.
- **Penanda siap panen otomatis** — scheduled job harian menandai apartemen yang mencapai `start_date + 30 hari` sebagai `ready_harvest` dan menampilkannya di Beranda.

#### Catatan Data Offline & Sinkronisasi

- **ID buatan perangkat** — semua entri lapangan (`stockings`, `feeding_logs`, `water_quality_logs`, `weight_samples`, `mortality_logs`, `harvests`, `task_photos`) memakai UUID v7 yang dibuat di perangkat sebagai `id` utama, bukan ID dari server. `sync_outbox.id` memakai ID yang sama sehingga entri yang terkirim ulang tidak pernah menghasilkan baris baru.
- **Idempotensi & kunci unik** — penulisan sinkron bersifat *upsert* berdasarkan `id` (`ON CONFLICT (id) DO NOTHING`). Selain itu ada kunci unik bisnis sebagai jaring kedua:
  - `culture_cycles`: satu siklus `active` per apartemen — *partial unique index* `UNIQUE (apartment_id) WHERE status = 'active'`.
  - `stockings`: satu baris per apartemen per siklus — `UNIQUE (cycle_id, apartment_id)`.
  - `feeding_logs`: satu catatan pakan per rak per hari — `UNIQUE (cycle_id, rack_label, (fed_at::date))`.
  - `water_quality_logs`: satu cek air per rak per minggu — `UNIQUE (cycle_id, rack_label, date_trunc('week', recorded_at))`.
  - `task_photos`: satu foto per tugas per entri — `UNIQUE (task_id, id)` dan `tasks.completed_at` hanya diisi bila foto sudah ada.
- **Urutan sinkronisasi (wajib berurutan)** — `stocking` → `task` (status selesai) → `feeding_log` / `water_log` / `weight_sample` / `mortality` → `photo` → `harvest`. Alasan: tebar masuk harus ada lebih dulu agar `cycle_id` valid; foto dikirim terakhir karena butuh `task_id` dan file fisiknya. Outbox diproses satu per satu per perangkat (bukan paralel) agar urutan ini terjaga; kegagalan pada satu entri menghentikan antrean perangkat itu dan dicoba ulang dengan *backoff* (mis. 30 detik → 2 menit → 10 menit → 30 menit).
- **Aturan pemenang konflik**
  - **Data master menang di server**: `batches`, `crab_apartments`, `apartment_assignments`, `task_templates`, `users`, `farms`. Perubahan dari perangkat untuk entitas ini ditolak dan entri ditandai `sync_status = 'conflict'`.
  - **Catatan lapangan di-merge, tidak ditimpa**: entri yang bentrok tetap disimpan dengan `sync_status = 'conflict'` + `conflict_reason`, lalu muncul sebagai **perlu ditinjau** di dashboard owner. Tidak ada `DELETE`/`UPDATE` diam-diam atas data lapangan.
  - **Bentrok khas**: apartemen sudah terisi oleh perangkat lain (stocking kedua), tugas sudah dicentang pekerja lain, pakan hari yang sama dicatat dua kali, atau `cycle_id` sudah ditutup panen saat entri air/pakan datang terlambat. Untuk kasus terakhir, entri tetap dimasukkan ke siklus lama (data historis tidak boleh hilang) dan diberi catatan "terlambat sinkron".
  - **Penyelesaian oleh owner** — owner memilih: terima entri, gabungkan (mis. jumlah pakan dijumlahkan), atau tolak dengan alasan. Keputusan tercatat di `sync_outbox` agar dapat diaudit.
- **`captured_at` vs waktu server** — semua laporan memakai `captured_at` (waktu kejadian di lapangan) sebagai acuan, bukan `synced_at`; jam perangkat yang menyimpang > 10 menit dari server diberi tanda agar tren harian tidak menyesatkan.
- **Retensi data lokal di perangkat** — data master (tugas, apartemen, SOP) disimpan maksimal **7 hari ke belakang** dan diperbarui setiap aplikasi online; entri yang sudah `synced` dipangkas dari outbox setelah **14 hari**; foto lokal dihapus hanya setelah server mengonfirmasi unggahan sukses (dan paling lambat **30 hari**). Bila perangkat penuh, aplikasi memprioritaskan penyimpanan entri yang belum tersinkron dan memberi peringatan ke pekerja.
- **Batas & pengaman** — entri offline yang tidak tersinkron > **7 hari** memicu notifikasi ke pekerja dan owner; login/logout saat masih ada entri `pending` diperingatkan (dan sesi ditahan) agar antrean tidak hilang saat akun berpindah perangkat. Perangkat tanpa unggahan sukses sama sekali tetap bisa bekerja, tetapi ringkasan harian owner akan menampilkan penanda "data menyusul" untuk apartemen terkait.
- **Unduhan untuk offline** — payload unduhan mencakup daftar tugas hari ini + 3 hari ke depan, apartemen tanggung jawab beserta status terakhir, halaman SOP & ambang batas air, dan daftar apartemen pada batch aktif. Ukurannya kecil (teks saja, tanpa foto lama) agar aman untuk kuota pekerja.


---

## 7. Tech Stack

Tech stack dipilih untuk kebutuhan **satu basis kode untuk web dan mobile**, biaya operasional rendah di awal, serta mudah dikembangkan tim kecil.

| Lapisan | Teknologi | Alasan Pemilihan |
|---|---|---|
| **Web Dashboard** | Next.js (App Router) + React + TypeScript | Satu framework untuk tampilan dan API; cepat, mudah di-deploy, ekosistem besar. |
| **Aplikasi Mobile** | Expo (React Native) + TypeScript | Satu kode untuk Android & iOS; mendukung kamera (foto bukti kerja), pemindai QR, dan notifikasi push. |
| **UI & Desain** | Tailwind CSS + shadcn/ui | Komponen siap pakai, konsisten, cepat diubah; mudah disesuaikan dengan identitas CrabHub. |
| **API & Logika Bisnis** | Next.js Route Handlers (REST) | Sederhana, terpusat, mudah diuji; perhitungan FCR/SR/HPP berada di satu tempat. |
| **Autentikasi & Peran** | Better Auth | Menangani login/logout, sesi aman, dan pemetaan peran owner/pekerja dengan konfigurasi minimal. |
| **Database** | PostgreSQL 16 self-hosted (container `postgres:16` via Docker Compose) | Andal untuk data transaksional dan multi-pengguna; mendukung tipe JSON untuk ambang batas kualitas air. Berjalan di server sendiri sehingga tidak ada biaya layanan cloud per-permintaan. SQLite hanya dipakai untuk pengembangan lokal tanpa Docker. |
| **ORM & Migrasi** | Drizzle ORM | Skema bertipe kuat, migrasi rapi, query ringan — cocok untuk TypeScript. |
| **Penyimpanan Foto** | MinIO self-hosted (S3-compatible, container Docker) | Menyimpan foto bukti kerja secara privat di server sendiri; bucket privat + URL bertanda tangan. API S3-compatible sehingga mudah dipindah ke storage lain bila perlu. |
| **Penyimpanan Lokal & Sinkronisasi (Offline-First)** | `expo-sqlite` (data tugas, apartemen, log) + `expo-file-system` (foto) + outbox queue + `@react-native-community/netinfo` (deteksi koneksi); ID entri dari `uuid` v7 di perangkat | Memungkinkan pekerja mencatat scan QR, timbang, pakan, cek air, dan foto tanpa internet; entri masuk outbox lokal lalu dikirim ulang secara idempoten saat online. Tanpa ini, alur inti akan terhenti total di area tambak yang sinyalnya lemah. |
| **Notifikasi** | Expo Push Notifications + Web Push | Mengirim pengingat tugas dan peringatan dini ke mobile pekerja dan dashboard owner. |
| **Laporan & Ekspor** | Library PDF/Excel di sisi server | Menghasilkan berkas HPP, rincian biaya, dan laba per apartemen yang siap dibagikan. |
| **QR Code Generator Apartemen** | Library `qrcode` (render server-side) + `pdf-lib` untuk label siap cetak | Membuat QR unik per apartemen dari `crab_apartments.code` dan menyusun label (QR + nomor + kode) dalam satu lembar cetak massal per batch; seluruh proses di server, tanpa layanan QR pihak ketiga. |
| **Grafik & Analitik** | Recharts / Tremor | Menampilkan tren bobot mingguan, SR, dan FCR dengan tampilan ringkas. |
| **Validasi Data** | Zod | Memastikan input angka air, pakan, dan bobot valid sebelum disimpan. |
| **Reverse Proxy & HTTPS** | nginx (container Docker) + Certbot (Let's Encrypt) | Menangani domain, terminasi TLS, dan meneruskan trafik ke web/API serta MinIO. Konfigurasi ditulis eksplisit di `nginx/conf.d/crabhub.conf` (server block, `proxy_pass`, header `X-Forwarded-*`, `client_max_body_size` untuk unggah foto); sertifikat diterbitkan dan diperbarui otomatis oleh container Certbot lewat webroot `/.well-known/acme-challenge`. |
| **Deployment** | Docker Compose self-hosted di satu VPS (`nginx`, `certbot`, `web`, `postgres`, `minio`) + EAS Build untuk aplikasi mobile | Menjalankan seluruh layanan di server sendiri dengan satu berkas `docker-compose.yml`; biaya tetap bulanan dan data tetap di tangan owner. Aplikasi mobile tetap didistribusikan lewat EAS Build. |
| **Pemantauan** | Docker healthcheck + log container + Sentry self-hosted (opsional) | Melacak container yang mati dan error aplikasi tanpa ketergantungan layanan analitik berbayar. |

### Catatan Implementasi
- **Monorepo ringan** (Turborepo) berisi paket bersama: skema database, tipe data, dan rumus perhitungan — dipakai baik oleh web maupun mobile agar angka selalu identik.
- **Ambang batas kualitas air** disimpan sebagai JSON di `farms.water_thresholds` sehingga owner bisa menyesuaikan tanpa perubahan kode.
- **Pengecekan otomatis** (kualitas air di luar batas, SR menurun, tugas terlewat) dijalankan melalui scheduled job untuk memicu notifikasi dan penanda peringatan dini.
- **Deployment self-hosted (Docker)** — satu berkas `docker-compose.yml` menjalankan lima service: `nginx` (reverse proxy + terminasi TLS), `certbot` (terbitkan & perbarui sertifikat Let's Encrypt), `web` (image Next.js standalone + API), `postgres` (PostgreSQL 16), dan `minio` (foto bukti kerja). Aplikasi mobile tidak ikut di-container; distribusinya lewat EAS Build.
- **Konfigurasi nginx** — dua server block: satu mengarah ke `web:3000` (halaman & API), satu ke `minio:9000` untuk akses berkas; keduanya memaksa redirect HTTP→HTTPS dan meneruskan header `X-Forwarded-Proto`/`X-Forwarded-For`. `client_max_body_size` dinaikkan (mis. 25 MB) agar unggah foto bukti kerja tidak ditolak. Berkas konfigurasi diperlakukan sebagai kode: disimpan di repo (`nginx/conf.d/`), bukan diubah manual di dalam container.
- **Sertifikat HTTPS** — Certbot memakai metode webroot; nginx menyajikan `/.well-known/acme-challenge/` dari volume bersama, dan `certbot renew` dijalankan berkala (loop harian atau timer) diikuti `nginx -s reload`. Pada instalasi pertama, sertifikat diterbitkan sekali dengan `--webroot` setelah DNS domain mengarah ke VPS.
- **Migrasi database** dijalankan sebagai langkah container sekali-jalan (job `migrate` yang dijalankan sebelum `web` start), bukan manual di server, sehingga urutan `docker compose up` selalu aman.
- **Volume persisten** untuk `postgres` (data) dan `minio` (foto); backup harian berupa dump `pg_dump` + sinkronisasi folder MinIO, disimpan di direktori host di luar container agar bisa disalin ke server lain.
- **Konfigurasi rahasia** (kredensial DB, secret Better Auth, kunci MinIO, domain) dibaca dari `.env` di server dan tidak pernah di-commit; disediakan `.env.example` sebagai acuan.
- **Healthcheck & restart policy** pada setiap service (`restart: unless-stopped`) agar layanan pulih otomatis setelah server reboot atau container crash.
- **QR apartemen** dibuat dari `crab_apartments.code` dengan isi tautan pendek (`/a/{code}`) sehingga QR bisa dicetak ulang tanpa menyimpan berkas gambar; label cetak dihasilkan saat diminta dan tidak perlu disimpan permanen.