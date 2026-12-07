# Product Requirement Document (PRD), Low-Level Design (LLD) & Entity Relationship Design (ERD)

## CrabHub

**Platform Digital Budidaya Kepiting Bakau Sistem Apartemen Crab**

| Informasi | Keterangan |
|---|---|
| Klien / Entitas | PT 104 Grup |
| Produk | CrabHub |
| Ruang Lingkup | Aplikasi Mobile Pekerja (Flutter), Web Dashboard Owner, REST API, Database, Offline Sync, Arsip Foto, Infrastruktur |
| Versi Dokumen | **1.0 Final** |
| Tanggal Dokumen | 07 Desember 2026 |

> Dokumen ini adalah baseline final kebutuhan bisnis, desain produk, rancangan teknis, dan model data CrabHub. Perubahan setelah versi ini dilakukan melalui *change request* dan menaikkan nomor versi.

## Document Control

| Item | Keterangan |
|---|---|
| Nama Dokumen | PRD, LLD & ERD CrabHub |
| Pemilik Bisnis | PT 104 Grup |
| Tujuan Dokumen | Menetapkan kebutuhan produk, arsitektur, API, sinkronisasi offline, model data, infrastruktur, dan aturan implementasi CrabHub |
| Target Pembaca | Manajemen, Product Owner, Solution Architect, Developer Web/Mobile, QA, DevOps, dan tim operasional tambak |
| Basis Teknis | Flutter (Riverpod, Android), CodeIgniter 4 (PHP 8.2), PostgreSQL 16, Nginx, Docker Compose, Google Drive (arsip foto), Firebase Cloud Messaging |
| Status | **Final**: seluruh keputusan D-1 s.d. D-9 telah ditetapkan |
| Lokasi | `prd.md` (dokumen induk yang dipelihara), `docs/CrabHub PRD LLD ERD v1.0 Final.pdf` (salinan resmi v1.0), `AGENT.md` (aturan AI agent) |

### Riwayat Versi

| Versi | Tanggal | Perubahan |
|---|---|---|
| 0.1 | 09 November 2026 | PRD awal: satu dokumen berisi produk, arsitektur, dan skema |
| 0.2 | 07 Desember 2026 | Review DevOps/arsitektur: 34 temuan; dokumen dipisah menjadi PRD, LLD, ERD |
| 0.3 | 07 Desember 2026 | Stack final ditetapkan (Flutter, CodeIgniter 4, PostgreSQL 16, GDrive) |
| **1.0** | **07 Desember 2026** | **Keputusan D-1 s.d. D-9 ditetapkan; dokumen difinalisasi** |

### Persetujuan

| Peran | Nama | Tanda Tangan | Tanggal |
|---|---|---|---|
| Disusun oleh (Solution Architect / DevOps) | | | |
| Diperiksa oleh (Product Owner) | | | |
| Disetujui oleh (Manajemen PT 104 Grup) | | | |

## Executive Summary

CrabHub mengubah budidaya kepiting bakau sistem *apartemen crab* (1 kepiting per box, ±360 box per batch) dari pencatatan manual menjadi operasional berbasis data. Pekerja lapangan menjalankan SOP harian lewat aplikasi Android yang tetap berfungsi **tanpa sinyal**: memindai QR box, menimbang, mencatat pakan dan kualitas air, serta melampirkan foto bukti. Owner memantau seluruh box, peringatan dini, dan kinerja batch dari web dashboard tanpa harus datang ke lokasi.

Nilai bisnis utamanya adalah angka yang dapat dipertanggungjawabkan: Survival Rate, FCR, HPP per ekor/kg, dan laba per box/batch dihitung otomatis di server dari transaksi nyata (tebar, pakan dari gudang virtual batch, biaya tambahan, panen). Setiap transaksi yang sudah diposting tidak bisa diedit bebas dan memiliki jejak audit.

| Dimensi | Arah Desain |
|---|---|
| Bisnis | Kendali siklus kepiting dari tebar sampai panen dengan HPP dan margin real per batch |
| Operasional | SOP harian per rak dengan bukti foto, cek air mingguan, dan peringatan dini |
| Supply chain | Pakan mengalir dari gudang tambak ke gudang virtual batch sebelum dipakai; stok tidak boleh minus |
| Teknologi | Flutter offline-first, CodeIgniter 4 REST API, PostgreSQL 16, Docker, arsip foto Google Drive |
| Operasi TI | Satu VPS self-hosted, uptime 99,5%, backup harian offsite (RPO 24 jam, RTO 4 jam) |

## Daftar Isi

| Bagian | Isi |
|---|---|
| Bagian 1: PRD | Overview, persona & peran, ruang lingkup, persyaratan fungsional & kriteria penerimaan, hak akses, NFR, KPI, aturan bisnis & perhitungan, fase rilis, user flow, keputusan final |
| Bagian 2: LLD | Arsitektur, stack, struktur repo, deployment Docker, API, offline sync, foto & GDrive, scheduler, keamanan, KPI/HPP, kontrol dokumen, backup, observability, CI/CD, pengujian |
| Bagian 3: ERD | Konvensi, pemetaan konsep ke tabel, diagram relasi, kamus data, index, status siklus, data di perangkat |
| Lampiran A | Hasil review PRD v0.1, keputusan owner, penetapan stack final, standar keamanan |
| Lampiran B | Rekomendasi langkah berikutnya |


# BAGIAN 1: Product Requirement Document (PRD)

PRD menjelaskan apa yang dibangun, untuk siapa, masalah apa yang diselesaikan, serta standar kualitas yang harus dipenuhi.

## 1. Overview

### 1.1 Produk
**CrabHub** adalah platform untuk mengelola budidaya kepiting bakau (mud crab) dengan sistem **apartemen crab**: 1 kepiting menempati 1 apartemen (box), dalam batch berkapasitas ±360 apartemen (bisa kurang/lebih). CrabHub terdiri dari:
- **Aplikasi mobile** (Flutter; **Android** untuk MVP, iOS setelah MVP) untuk pekerja lapangan, bisa dipakai **tanpa internet**.
- **Web dashboard** (responsif) untuk owner/manajer.

Struktur organisasi: **Perusahaan → Tambak (site) → Gudang (warehouse)**. Setiap batch memiliki **gudang virtual** tempat pakan dipindahkan dari gudang tambak sebelum dipakai.

### 1.2 Masalah
Budidaya masih dicatat manual di buku, grup chat, dan ingatan pekerja. Akibatnya:
- **Tugas harian tidak terkontrol.** Owner tidak tahu apakah SOP benar-benar dikerjakan.
- **Kematian terlambat diketahui.** Penurunan kualitas air baru disadari setelah banyak kepiting mati, sehingga Survival Rate (SR) turun.
- **Biaya tidak terlacak.** Bibit, pakan, dan operasional tercampur, sehingga HPP per ekor dan laba tidak diketahui.
- **Data tersebar.** Riwayat tebar, bobot, dan foto kondisi tidak terpusat.

### 1.3 Tujuan
1. **Standarisasi operasional**: SOP harian dieksekusi dengan bukti foto dan timestamp otomatis.
2. **Mitigasi mortalitas**: SR ≥ 90% lewat pemantauan suhu, salinitas, DO, dan peringatan dini.
3. **Optimalisasi pakan & pertumbuhan**: tren bobot mingguan, FCR 2,0–2,8.
4. **Transparansi finansial**: HPP per ekor, rincian biaya, margin, dan laba per apartemen/batch otomatis.

### 1.4 Nilai bagi pengguna
> Owner memantau seluruh apartemen (±360 per batch) dari mana saja; pekerja punya daftar tugas jelas yang bisa dicentang walau tanpa sinyal.

## 2. Persona & Peran

| Peran | Kanal | Tanggung jawab | Menu |
|---|---|---|---|
| **Owner** | Web | Pemilik tambak, keputusan bisnis, keuangan, akun | Beranda, Budidaya, Analitik, Catatan, Profil |
| **Manager** | Web | Operasional harian atas nama owner | Sama dengan owner, **tanpa** Analitik keuangan & Kelola akun |
| **Pekerja lapangan** | Mobile | Eksekusi SOP, tebar, catat pakan/air/bobot/mortalitas/panen | Tugas, Apartemen, Riwayat, Profil |

Tim lapangan umumnya 1–2 orang per tambak dan memakai satu daftar tugas bersama.

Peran diimplementasikan sebagai *responsibility*: `CRAB_OWNER`, `CRAB_MANAGER`, `CRAB_WORKER`, dengan hak baca/tambah/ubah/hapus per menu. Akses data dibatasi per perusahaan/tambak/gudang yang ditetapkan untuk user.

## 3. Ruang Lingkup

**Termasuk:** tebar bibit → perawatan harian → pemantauan air & pertumbuhan → karantina → panen → analisis biaya & laba; stok pakan gudang; label QR apartemen; mode offline.

**Tidak termasuk (MVP):** pembelian ke pemasok (PO), integrasi marketplace penjualan, akuntansi pajak/GL, aplikasi mobile untuk owner, aplikasi iOS, integrasi timbangan digital (Bluetooth), sensor IoT kualitas air, integrasi data ke sistem ERP lain (dimungkinkan nanti karena struktur tabel fondasi memakai standar ERP).

## 4. Persyaratan Fungsional

Prioritas: **P0** wajib MVP · **P1** penting · **P2** bisa menyusul.

| Kode | Persyaratan | Pri | Fase | Kriteria penerimaan (ringkas) |
|---|---|---|---|---|
| F-01 | Pekerja melihat daftar tugas hari ini sesuai jadwal batch & rak tanggung jawabnya. | P0 | 2 | Tugas hari ini (zona waktu tambak) tampil ≤ 2 dtk, juga offline dari data terakhir yang diunduh. |
| F-02 | Tugas yang templatenya **mewajibkan foto** hanya bisa ditandai selesai setelah foto dilampirkan; waktu selesai tercatat otomatis. | P0 | 2 | Tombol Selesai nonaktif tanpa foto untuk tugas `requires_photo`; server menolak penyelesaian tanpa metadata foto. |
| F-03 | Setiap apartemen punya kode QR unik yang membuka data apartemen saat dipindai. | P0 | 1 | Memindai QR membuka apartemen yang benar ≤ 1 dtk, juga offline. |
| F-04 | Pekerja mencatat suhu, salinitas, DO (dan pH opsional) per rak pada cek mingguan; sistem memberi saran tindakan bila di luar ambang. | P0 | 2 | Nilai di luar ambang memunculkan saran + notifikasi ke owner. |
| F-05 | Pekerja mencatat pakan harian **per rak** (1×/hari) dan bobot sampel mingguan. | P0 | 2 | Pencatatan pakan kedua untuk rak & hari yang sama ditandai bentrok, bukan diduplikasi. |
| F-06 | Sistem menghitung FCR, SR, HPP per ekor, rincian biaya, dan laba per apartemen & per batch secara otomatis (aturan §8). | P1 | 3 | Setiap angka dapat ditelusuri ke data asalnya (drill-down). |
| F-07 | Owner melihat ringkasan apartemen per batch (terisi/kosong/karantina), status pembesaran, peringatan dini, dan tren bobot. | P0 | 1 | 360 apartemen tampil ≤ 2 dtk. |
| F-08 | Laporan keuangan dapat diunduh (PDF/Excel). | P1 | 3 | Berkas sesuai dengan angka di layar Analitik. |
| F-09 | Sistem mendukung peran Owner, Manager, Pekerja dengan menu & hak akses berbeda. | P0 | 1 | Akses ke data/menu di luar peran mengembalikan 403. |
| F-10 | Owner menambah/menonaktifkan akun pekerja dan menetapkan rak/apartemen tanggung jawabnya. | P0 | 1 | Akun nonaktif tidak bisa login dan sesinya dicabut ≤ 1 menit. |
| F-11 | Sistem mengingatkan tugas yang belum dikerjakan sesuai jadwal (push FCM + **notifikasi lokal** di perangkat). | P1 | 2 | Pengingat tetap muncul saat perangkat offline. |
| F-12 | Semua foto bukti dapat dilihat per tugas, per rak, dan per apartemen; foto disimpan di server dan diarsipkan otomatis ke Google Drive perusahaan. | P1 | 2 | Galeri dapat difilter per tanggal & pekerja; foto tetap bisa dibuka setelah diarsipkan. |
| F-13 | Owner membuat, mengunduh (PNG/PDF), dan mencetak label QR, satuan atau massal per rak/batch. | P0 | 1 | 360 label tergenerate ≤ 30 dtk; cetak ulang tidak mengubah isi QR. |
| F-14 | Tebar bibit lewat alur baku: pindai QR → timbang → simpan → masukkan ke box. | P0 | 2 | Box yang sudah terisi menolak tebar kedua; bobot awal tersimpan sebagai baseline. |
| F-15 | Sistem menjadwalkan pakan 1×/hari dan cek air 1×/minggu, serta menandai siklus **siap panen** pada hari ke-`duration_days`. | P0 | 1–2 | Durasi dan jadwal dapat diubah owner per batch. |
| F-16 | Alur inti (pindai QR, tebar, pakan, cek air, centang tugas, foto, mortalitas, ambil pakan) berjalan **tanpa internet** dan tersinkron otomatis. | P0 | 2 | Mode pesawat: semua alur inti bisa diselesaikan; tidak ada data hilang setelah aplikasi ditutup paksa. |
| F-17 | Status sinkron per entri (tersimpan di perangkat / menunggu / tersinkron / gagal / perlu ditinjau) dan penyelesaian bentrok oleh owner (terima / gabung / tolak). | P0 | 2 | Bentrok tidak pernah menimpa data diam-diam; keputusan owner tercatat. |
| F-18 | Owner membuat batch: target apartemen (default 360), pemilihan rak/apartemen, Rak Karantina ≥ 10% dari total box, masa pembesaran. | P0 | 1 | Batch tidak bisa diaktifkan bila karantina < 10%. |
| F-19 | Pekerja mencatat pengambilan pakan dari gudang tambak ke **gudang virtual batch** (jenis, jumlah), juga offline; pemberian pakan harian memotong stok gudang virtual. | P1 | 2 | Pakan tidak bisa dipakai tanpa dipindah dulu ke gudang virtual; stok tidak boleh minus; selisih saat sinkron ditandai untuk ditinjau. |
| F-20 | Tugas SOP harian/mingguan dengan sub-tugas per rak (termasuk Rak Karantina) atau per langkah; laporan masalah air di luar jadwal. | P0 | 2 | Tugas selesai saat semua sub-tugas selesai; foto wajib hanya untuk filter, cleaning, kasih pakan (1 foto per tugas). |
| F-21 *(baru)* | Pekerja memindahkan kepiting sakit ke box Rak Karantina dengan memindai QR asal → QR tujuan. | P1 | 2 | Riwayat siklus tetap utuh; box asal kembali kosong. |
| F-22 *(baru)* | Pekerja mencatat kematian dan panen per apartemen (bobot, grade FI/BS/STI). | P0 | 2 | Box kembali kosong; siklus tertutup. |
| F-23 *(baru)* | Owner/manager dapat menginput manual di web: tebar, bobot, cek air, mortalitas (fallback & Fase 1). | P1 | 1 | Entri web ditandai sumber `web`. |
| F-24 *(baru)* | Owner mencatat penerimaan pakan ke gudang (jenis, jumlah, harga) dan biaya tambahan batch. | P1 | 1 | Stok & biaya pakan dihitung dari data ini (harga rata-rata tertimbang). |
| F-25 *(baru)* | Panen dari mobile tersimpan sebagai **draft**; owner melengkapi pembeli & harga lalu memposting. | P0 | 2–3 | Panen yang sudah diposting tidak bisa diubah; koreksi lewat pembalikan (reversal). |
| F-26 *(baru)* | Aplikasi mobile memeriksa versi minimum saat online dan meminta update tanpa menghapus data yang belum terkirim. | P1 | 2 | Build lama tidak bisa mengirim data sampai diperbarui; antrean tetap utuh. |

## 5. Matriks Hak Akses (ringkas)

| Kemampuan | Owner | Manager | Pekerja |
|---|:-:|:-:|:-:|
| Kelola batch, rak, apartemen, cetak QR | ✓ | ✓ | – |
| Kelola akun & penugasan | ✓ | – | – |
| Ubah ambang air & SOP | ✓ | ✓ | – |
| Lihat Beranda/Budidaya/Catatan | ✓ | ✓ | – |
| Analitik keuangan & unduh laporan | ✓ | – | – |
| Tinjau bentrok sinkron | ✓ | ✓ | – |
| Kerjakan tugas, tebar, pakan, air, mortalitas, panen | (web manual) | (web manual) | ✓ |

Semua akses dibatasi ke tambak tempat pengguna terdaftar.

## 6. Persyaratan Non-Fungsional (sisi produk)

| Aspek | Target |
|---|---|
| Kemudahan pakai | 1 tugas (buka → foto → centang) ≤ 60 dtk; Bahasa Indonesia dengan istilah tambak. |
| Kinerja | Daftar tugas & ringkasan 360 apartemen ≤ 2 dtk di jaringan seluler standar (p95). |
| Offline-first | Alur inti F-16 berjalan tanpa internet; tidak ada layar galat jaringan. |
| Keandalan data | Tidak ada entri hilang karena koneksi putus/aplikasi ditutup; setiap entri punya jejak siapa & kapan. |
| Konsistensi sinkron | Idempoten (kirim ulang tidak menggandakan data); master dimenangkan server; data lapangan di-merge & ditinjau. |
| Ketersediaan | Server 99,5% per bulan; pekerja tetap bisa bekerja saat server mati (offline). |
| Pemulihan | RPO ≤ 24 jam, RTO ≤ 4 jam. |
| Keamanan & privasi | Isolasi data per tambak; foto privat; data pribadi mengikuti UU PDP No. 27/2022. |
| Akurasi | FCR, SR, HPP konsisten & dapat ditelusuri (auditable). |
| Biaya | Self-hosted di 1 VPS dengan Docker Compose. Layanan eksternal yang dipakai (gratis/tanpa biaya per-request): Firebase Cloud Messaging, Google Drive perusahaan (arsip foto), Play Store. |
| Auditability | Setiap transaksi menyimpan pembuat, pengubah, pemosting, waktu, dan perangkat; transaksi yang sudah diposting tidak bisa diedit bebas. |
| Skalabilitas | Beberapa batch @±360 apartemen berjalan bersamaan, puluhan pengguna per tambak, tanpa perubahan arsitektur. |

## 7. Indikator Keberhasilan

| KPI | Target | Cara ukur |
|---|---|---|
| Kepatuhan SOP | ≥ 90% tugas harian selesai (dengan foto bila wajib) dalam bulan pertama | `tasks.status = done` / total tugas |
| SR | ≥ 90% per batch | §8 |
| Respons masalah air | Tercatat pada cek mingguan atau < 24 jam setelah laporan pekerja | Selisih `water_reports.captured_at` → ditinjau |
| FCR | 2,0–2,8 | §8 |
| Adopsi owner | Dashboard dibuka ≥ 3×/minggu; laporan diunduh tiap akhir batch | Log akses |
| Kualitas sinkron *(baru)* | ≥ 99% entri tersinkron ≤ 24 jam setelah perangkat online | `sync_events` |

Baseline diukur selama 2 minggu pertama sebelum target dievaluasi.

## 8. Aturan Bisnis & Perhitungan

- **1 apartemen = 1 kepiting.** Box terisi hanya lewat tebar yang tercatat; tidak ada kepiting di box tanpa data.
- **Masa pembesaran** = `duration_days` batch (default 30, rentang 25–35). Siap panen = `start + duration_days`.
- **Rutinitas default:** pakan 1×/hari per rak, cek air 1×/minggu per rak, sampling air harian di luar sistem (dilaporkan hanya bila tidak normal), timbang sampel mingguan.
- **Ambang air default:** suhu 26–32 °C, salinitas 15–30 ppt, DO ≥ 4 mg/L (dapat diubah owner).
- **Rak Karantina** ≥ 10% total box batch; tidak dipakai untuk tebar.
- **SR batch** = (ekor ditebar − ekor mati) ÷ ekor ditebar. Dihitung per batch dan per rak, bukan per apartemen.
- **FCR batch** = total pakan diberikan (kg) ÷ (bobot panen + bobot hidup terakhir − bobot tebar) (kg).
- **Pakan per apartemen (perkiraan)** = pakan rak hari itu ÷ jumlah box terisi di rak pada hari itu.
- **Alur pakan:** penerimaan ke gudang tambak → pindah ke gudang virtual batch (pengambilan) → pemakaian harian per rak. Stok di setiap gudang tidak boleh minus.
- **Biaya pakan** = kg pakan diberikan × harga rata-rata tertimbang dari stok gudang (tidak dicatat ulang di biaya tambahan).
- **Status dokumen:** `DRAFT` → `POSTED` (berdampak ke stok/populasi/biaya) → `CLOSED`; dokumen `POSTED` hanya bisa dikoreksi lewat reversal/adjustment yang tercatat.
- **Status batch:** `DRAFT` → `ACTIVE` → `HARVESTING` → `CLOSED` (atau `CANCELLED`). Batch ditutup setelah tidak ada kepiting hidup dan sisa pakan gudang virtual dikembalikan.
- **Biaya bibit** = harga per ekor saat tebar.
- **Biaya operasional batch** dibagi rata ke apartemen yang pernah terisi di batch tersebut.
- **Restock di tengah batch:** box yang kosong karena kematian boleh diisi kepiting baru; siklus baru punya tanggal mulai dan tanggal siap panen sendiri, dan tetap dihitung dalam batch yang sama.
- **HPP per ekor** = total biaya batch ÷ ekor dipanen.
- **Laba per apartemen** = pendapatan panen apartemen − (bibit + pakan teralokasi + operasional teralokasi).
- **Konflik sinkron:** master (batch, rak, apartemen, penugasan, SOP, akun) dimenangkan server; data lapangan disimpan & ditandai *perlu ditinjau*. Owner memilih terima, gabung, atau tolak dengan alasan.

## 9. Fase Rilis

| Fase | Platform | Isi | Prasyarat |
|---|---|---|---|
| **1: Fondasi** | Web | Akun & peran, tambak/rak/apartemen, batch, QR, SOP & ambang air, stok & pengeluaran, input manual (F-23), Beranda & Budidaya | – |
| **2: Lapangan** | Mobile | Tugas & sub-tugas, tebar, pakan, air, foto, mortalitas, karantina, panen, offline & sinkron, notifikasi; web: Catatan (tinjau bentrok, galeri) | Fase 1 di produksi |
| **3: Analitik** | Web | FCR/SR/HPP/laba, laporan PDF/Excel | Data ≥ 1 batch penuh |

## 10. User Flow

### 10.1 Owner (web)
1. Login → **Beranda**.
2. Daftarkan rak & apartemen (sekali), lalu cetak QR dan tempel di box.
3. Buat batch: pilih rak/apartemen, Rak Karantina ≥ 10%, durasi → aktifkan (tugas terjadwal otomatis).
4. Daftarkan pekerja dan tetapkan raknya.
5. Pantau: terisi/kosong/karantina, hari ke-N, peringatan dini, tren bobot, kepatuhan tugas.
6. Tinjau bukti foto dan entri bentrok di **Catatan**.
7. Fase 3: evaluasi FCR/SR, HPP, laba; unduh laporan.

### 10.2 Pekerja (mobile)
1. Login (sekali, saat online) → tab **Tugas** (data diunduh untuk offline).
2. Kerjakan tugas per waktu: ganti filter, cleaning & drain, cek mortalitas pagi, prepare pakan (ambil dari gudang), kasih pakan per rak, cek mortalitas sore, closingan.
3. Untuk tugas berfoto: ambil 1 foto → centang sub-tugas per rak → Selesai.
4. Mingguan: cek air per rak, timbang sampel.
5. Insidental: laporkan masalah air, catat kematian, pindah ke karantina.
6. Semua entri tersimpan di HP dan terkirim otomatis saat ada sinyal; status sinkron terlihat per entri.

### 10.3 Tebar bibit (Scan → Timbang → Simpan → Masuk box)
1. Pindai QR box → sistem memastikan box **kosong**, bukan karantina, dan termasuk batch aktif.
2. Timbang → isi bobot (gram), grade, asal bibit.
3. Simpan → box **terisi**, siklus dimulai, siap panen = hari ini + `duration_days`.
4. Masukkan kepiting ke box.
5. Gagal (QR tak terbaca, bobot tidak valid, box terisi) → ditolak dengan pesan jelas.

### 10.4 Panen
Pindai QR → isi bobot & grade → siklus ditutup → box kosong → (Fase 3) HPP & laba diperbarui.

### 10.5 Offline
Unduh data saat online → bekerja tanpa sinyal (validasi lokal) → status "menunggu" → kembali bersinyal → kirim berurutan → "tersinkron" atau "perlu ditinjau" (owner diberi notifikasi) → gagal berulang ditampilkan dengan penyebab yang bisa ditindaklanjuti.

## 11. Asumsi & Batasan
- Jaringan seluler di tambak tidak bisa diandalkan; jaringan hanya wajib untuk sinkronisasi.
- Satu pekerja bisa bertanggung jawab atas beberapa rak.
- Perangkat pekerja Android ≥ 10 dengan kamera; dapat berbagi 1 perangkat untuk 1–2 orang.
- Zona waktu operasional mengikuti tambak (default WIB).

## 12. Keputusan Final

| # | Keputusan |
|---|---|
| D-1 | Box apartemen = aset fisik yang dipakai ulang antar batch; QR dicetak sekali. |
| D-2 | Foto bukti disimpan di server dan diarsipkan otomatis ke Google Drive perusahaan. |
| D-3 | Fase 1 (web) menyediakan input manual tebar, bobot, cek air, dan mortalitas. |
| D-4 | Biaya operasional batch dibagi rata ke box yang pernah terisi di batch tersebut. |
| D-5 | Target layanan: uptime 99,5%/bulan, RPO 24 jam, RTO 4 jam. |
| D-6 | Manager = semua menu owner kecuali Analitik keuangan dan Kelola akun. |
| D-7 | Restock box kosong di tengah batch diperbolehkan (siklus baru). |
| D-8 | Aplikasi Flutter memakai state management Riverpod. |
| D-9 | MVP mobile hanya Android; iOS setelah MVP. |

Perubahan atas keputusan ini dilakukan lewat *change request* dan menaikkan versi dokumen.


# BAGIAN 2: Low-Level Design (LLD)

LLD menerjemahkan kebutuhan PRD menjadi rancangan teknis yang dapat langsung dipakai developer dan DevOps.

## 1. Arsitektur Sistem

```mermaid
flowchart TB
    subgraph Client["Client Layer"]
        M["Flutter Mobile App<br/>Pekerja · offline-first<br/>SQLite (drift) + sync queue"]
        W["Web Dashboard<br/>CI4 Views + Bootstrap/jQuery<br/>Owner & Manager"]
    end
    M --> N["Nginx / HTTPS<br/>Reverse proxy, TLS, rate limit"]
    W --> N
    N --> API["CodeIgniter 4<br/>REST API /api/mobile/crab/* + Web controllers"]
    API --> DB[("PostgreSQL 16<br/>fnd_/hr_/mtl_ + crab_")]
    API --> FS[("Volume evidence<br/>writable/uploads/crab_evidence")]
    CRON["Scheduler<br/>php spark crab:*"] --> DB
    CRON --> FS
    CRON -- Apps Script Web App --> GD[("Google Drive<br/>arsip evidence")]
    CRON -- FCM --> M
    BK["Backup<br/>pg_dump + evidence"] --> DB
    BK --> FS
    BK --> OFF[("Offsite / GDrive backup")]
```

| Layer | Komponen | Fungsi |
|---|---|---|
| Client | Flutter Mobile App | Tugas, tebar, pakan, air, foto, panen; offline-first, sync queue, kamera & QR |
| Client | Web Dashboard (CI4 Views) | Master data, batch, QR, pemantauan, tinjau bentrok, analitik, laporan |
| Gateway | Nginx + HTTPS (Certbot) | Reverse proxy, SSL termination, security header, rate limit |
| Backend | CodeIgniter 4 REST API | Business logic, validasi, autentikasi, posting transaksi, JSON |
| Database | PostgreSQL 16 | Master, transaksi, stock ledger, KPI cache, audit |
| Storage | Volume lokal + Google Drive | Evidence foto; GDrive diunggah async oleh scheduler |
| Job | Scheduler / `php spark` commands | Generate tugas, siap panen, alert, upload GDrive, KPI cache, backup |

## 2. Stack & Versi

| Area | Teknologi | Catatan |
|---|---|---|
| Bahasa server | PHP 8.2 | image dasar `php:8.2-apache` |
| Framework | CodeIgniter 4 (`codeigniter4/framework ^4.5`) | pin minor version, jangan `^4.0` |
| DB driver | `Postgre` (ext `pgsql`, `pdo_pgsql`) | |
| Auth mobile | Bearer token opak per perangkat (tabel `fnd_user_tokens`, hash SHA-256) | lihat §8 |
| Auth web | Session CI4 (handler `DatabaseHandler` agar aman saat scale/restart) | bukan file session |
| Password | `password_hash()` / `password_verify()` (argon2id/bcrypt) | |
| UI web | CI4 Views + Bootstrap 4/5 + jQuery 3.7 + DataTables + SweetAlert2 + Bootstrap Icons | jQuery minimal 3.7 (versi lama punya kerentanan yang diketahui) |
| Grafik | Chart.js 4 | tren bobot, SR, FCR, donat biaya |
| QR | `chillerlan/php-qrcode` (atau `endroid/qr-code`) | render server-side |
| PDF | `dompdf/dompdf` | label QR massal & laporan |
| Excel | `phpoffice/phpspreadsheet` | ekspor laporan |
| GDrive | Google Apps Script Web App atau `google/apiclient` (service account) | disarankan Shared Drive perusahaan |
| Push | Firebase Cloud Messaging (HTTP v1) | dikirim dari scheduler |
| Test server | PHPUnit 10 | |
| Mobile | Flutter (stable) + Dart 3 | |
| Mobile packages | `drift`/`sqflite` (DB lokal & queue), `dio` (HTTP), `connectivity_plus`, `workmanager` (sync latar), `mobile_scanner` (QR), `image_picker`/`camera` + `flutter_image_compress`, `flutter_secure_storage` (token), `firebase_messaging` + `flutter_local_notifications`, `uuid` (v7), `package_info_plus` | state management **Riverpod** (`flutter_riverpod`); target **Android** (minSdk 29 / Android 10) untuk MVP |
| Container | Docker + Docker Compose v2 | |
| Proxy | Nginx 1.27 + Certbot | |

## 3. Struktur Repositori

Dua repo terpisah:

```
crabhub-web-cms/                      # CodeIgniter 4 (web + API)
  app/
    Config/Routes.php                 # grup 'api/mobile/crab' & web
    Controllers/
      Api/CrabAuth.php                # login, logout, refresh, app-version
      Api/CrabMobile.php              # bootstrap, delta, transaksi mobile
      Api/CrabSync.php                # offline-sync batch
      Api/CrabEvidence.php            # upload berkas foto
      Crab/Dashboard.php  Crab/Batch.php  Crab/Apartment.php  Crab/QrLabel.php
      Crab/Monitoring.php Crab/SyncReview.php Crab/Analytics.php Crab/Setting.php
      Setup/User.php Setup/Responsibility.php Setup/Menu.php Setup/Item.php
    Services/                         # logika bisnis (bukan di controller)
      Crab/StockingService.php  FeedingService.php  StockService.php
      Crab/TaskService.php  HarvestService.php  KpiService.php  SyncService.php
      Crab/EvidenceService.php  EvidenceGDriveQueueService.php  DocSequenceService.php
    Filters/ApiAuthFilter.php  WebAuthFilter.php  MenuAccessFilter.php  HttpsRedirect.php
    Commands/                         # php spark crab:*
    Database/Migrations/  Database/Seeds/
    Models/  Views/crab/  Helpers/  Language/id/
  public/assets/                      # bootstrap, jquery, datatables, chart.js (vendor lokal, bukan CDN)
  tests/                              # PHPUnit
  docker/ nginx/ Dockerfile docker-compose.yml docker-compose.prod.yml .env.example

crabhub-mobile/                       # Flutter
  lib/core/ (api, db, sync, auth)  lib/features/ (tasks, stocking, feeding, water, harvest, evidence)
  test/  integration_test/
```

## 4. Deployment (Docker Compose)

### 4.1 Service produksi

| Service | Image | Port | Catatan |
|---|---|---|---|
| `nginx` | `nginx:1.27-alpine` | 80, 443 publik | satu-satunya port terbuka |
| `certbot` | `certbot/certbot` | – | renew 12 jam + reload nginx |
| `app` | `crabhub-web:<tag>` (base `php:8.2-apache` atau `php:8.2-fpm`) | 80 internal | `CI_ENVIRONMENT=production`, tanpa bind-mount source |
| `migrate` | `crabhub-web:<tag>` | – | one-shot `php spark migrate --all`; `app` menunggu `service_completed_successfully` |
| `scheduler` | `crabhub-web:<tag>` + `supercronic` | – | menjalankan `php spark crab:*` sesuai crontab (§7) |
| `db` | `postgres:16-alpine` | 5432 **internal saja** | volume `pgdata` |
| `backup` | `postgres:16-alpine` + `restic` | – | §11 |

Volume: `pgdata`, `evidence` (→ `/var/www/html/writable/uploads/crab_evidence`), `writable_logs`, `certbot_conf`, `certbot_www`.

**Perbedaan wajib antara compose dev (`docker-compose.yml`) dan produksi (`docker-compose.prod.yml`):**
- Jangan expose `5432` dan jangan menjalankan `pgadmin` di server produksi (gunakan SSH tunnel bila perlu).
- Password DB dan pgAdmin tidak di-hardcode; semua dari `.env`.
- Jangan bind-mount source `.:/var/www/html`; image dibangun di CI.
- Tag image tetap (bukan `latest`), `healthcheck` untuk `app` (`/health`), dan rotasi log `json-file` (`max-size: 10m`, `max-file: 5`).
- `docker/initdb/*.sql` hanya untuk dev; produksi memakai **CI4 Migrations**.

### 4.2 Nginx

```nginx
limit_req_zone $binary_remote_addr zone=login:10m rate=10r/m;
limit_req_zone $binary_remote_addr zone=api:10m   rate=20r/s;

server { listen 80; server_name crab.example.com;
  location /.well-known/acme-challenge/ { root /var/www/certbot; }
  location / { return 301 https://$host$request_uri; } }

server {
  listen 443 ssl; http2 on; server_name crab.example.com;
  ssl_certificate     /etc/letsencrypt/live/crab.example.com/fullchain.pem;
  ssl_certificate_key /etc/letsencrypt/live/crab.example.com/privkey.pem;
  add_header Strict-Transport-Security "max-age=31536000" always;
  add_header X-Content-Type-Options nosniff always;
  add_header X-Frame-Options SAMEORIGIN always;
  client_max_body_size 8m;                         # foto terkompresi ≤ 1 MB, cadangan
  location = /api/mobile/crab/login { limit_req zone=login burst=5; proxy_pass http://app; }
  location /login                   { limit_req zone=login burst=5; proxy_pass http://app; }
  location /api/                    { limit_req zone=api burst=40;  proxy_pass http://app; }
  location ~ ^/(writable|\.env|\.git) { deny all; }
  location / { proxy_pass http://app; }
  proxy_set_header Host $host;
  proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
  proxy_set_header X-Forwarded-Proto $scheme;
}
```
Evidence **tidak** disajikan langsung oleh nginx; diakses lewat controller yang memeriksa hak akses (§6.5).

### 4.3 Server
2 vCPU · 4 GB RAM · 80 GB SSD · Ubuntu LTS. Estimasi per batch (360 box, 30 hari): DB < 50 MB, foto ±3 tugas/hari × 30 × ~300 KB ≈ 30 MB + foto kematian/panen.

### 4.4 Konfigurasi (`.env`, pola CI4)
```
CI_ENVIRONMENT=production
app.baseURL=https://crab.example.com/
app.appTimezone=Asia/Jakarta
database.default.hostname=db
database.default.database=crab_erp_db
database.default.username=crab_app
database.default.password=
database.default.DBDriver=Postgre
encryption.key=
session.driver=CodeIgniter\Session\Handlers\DatabaseHandler
session.savePath=ci_sessions
CRAB_TOKEN_TTL_DAYS=30
CRAB_EVIDENCE_PATH=writable/uploads/crab_evidence
CRAB_GDRIVE_APPSCRIPT_URL=
CRAB_GDRIVE_APPSCRIPT_TOKEN=
CRAB_GDRIVE_FOLDER_ID=
FCM_PROJECT_ID=
FCM_SERVICE_ACCOUNT_JSON=/run/secrets/fcm.json
CRAB_MIN_APP_BUILD=
```
`.env` tidak di-commit; `.env.example` berisi kunci tanpa nilai. User DB aplikasi (`crab_app`) **bukan** superuser `postgres`.

## 5. API

### 5.1 Konvensi
- Prefix mobile: `/api/mobile/crab/...`; endpoint web AJAX: `/crab/ajax/...`.
- Header: `Authorization: Bearer <token>`, `X-Device-Id`, `X-App-Version`, `X-App-Build`.
- **Format respons standar:**
```json
{ "error_code": "200", "status": "success", "message": "OK", "data": { } }
{ "error_code": "APARTMENT_OCCUPIED", "status": "error", "message": "Box AP-0123 sudah terisi.", "data": [] }
```
  Pada error, `error_code` berisi **kode bisnis** (bukan `"200"`), dan HTTP status sesuai (400/401/403/404/409/422/426/429/500).
- Alur handler: `ApiAuthFilter` → `apiContext()` (company/site/warehouse dari `fnd_user_io`, ditolak bila tidak diizinkan) → cek `fnd_resp_role` → validasi (CI4 Validation) → Service dalam `transBegin/transCommit` → `xxt_audit_trail`.
- Nomor dokumen lewat `DocSequenceService` (`fnd_doc_sequences ... FOR UPDATE`).
- List besar wajib paginasi (`page`, `per_page` ≤ 200) atau server-side DataTables.

### 5.2 Endpoint mobile

| Method | Path | Handler | Fungsi |
|---|---|---|---|
| POST | `/api/mobile/crab/login` | `Api\CrabAuth::login` | login → token per perangkat |
| POST | `/api/mobile/crab/logout` | `Api\CrabAuth::logout` | cabut token (ditolak bila klien masih punya antrean, dicek di klien) |
| GET/POST | `/api/mobile/crab/app-version/check` | `Api\CrabAuth::appVersion` | versi minimum/terbaru (`fnd_mobile_app_versions`) |
| GET | `/api/mobile/crab/legal-context` | `Api\CrabMobile::legalContext` | company/site/warehouse user |
| GET | `/api/mobile/crab/bootstrap` | `Api\CrabMobile::bootstrap` | snapshot offline (rak, box, siklus aktif, template, tugas hari ini+3, stok virtual, ambang air) + `sync_cursor` |
| GET | `/api/mobile/crab/changes?since=` | `Api\CrabMobile::changes` | delta master sejak cursor |
| GET | `/api/mobile/crab/apartment/{code}` | `Api\CrabMobile::apartment` | detail box hasil pindai (online) |
| POST | `/api/mobile/crab/stocking` | `Api\CrabMobile::stocking` | tebar (F-14) |
| POST | `/api/mobile/crab/weight-sample` | `Api\CrabMobile::weightSample` | bobot mingguan |
| POST | `/api/mobile/crab/mortality` | `Api\CrabMobile::mortality` | kematian |
| POST | `/api/mobile/crab/transfer` | `Api\CrabMobile::transfer` | pindah ke/dari karantina |
| POST | `/api/mobile/crab/harvest` | `Api\CrabMobile::harvest` | panen per ekor (line ke header DRAFT) |
| POST | `/api/mobile/crab/stock-transfer` | `Api\CrabMobile::stockTransfer` | ambil pakan dari gudang → gudang virtual batch |
| POST | `/api/mobile/crab/feeding` | `Api\CrabMobile::feeding` | pakan per rak per hari |
| POST | `/api/mobile/crab/water-log` | `Api\CrabMobile::waterLog` | cek air mingguan per rak |
| POST | `/api/mobile/crab/water-report` | `Api\CrabMobile::waterReport` | laporan masalah air |
| POST | `/api/mobile/crab/task-line` | `Api\CrabMobile::taskLine` | centang sub-tugas |
| POST | `/api/mobile/crab/task-complete` | `Api\CrabMobile::taskComplete` | selesaikan tugas |
| POST | `/api/mobile/crab/evidence/meta` | `Api\CrabEvidence::meta` | metadata foto (tanpa berkas) |
| POST | `/api/mobile/crab/evidence/upload` | `Api\CrabEvidence::upload` | berkas foto `multipart/form-data` |
| POST | `/api/mobile/crab/offline-sync` | `Api\CrabSync::batch` | kirim ≤ 50 transaksi antrean sekaligus (§6) |
| POST | `/api/mobile/crab/device` | `Api\CrabMobile::device` | registrasi perangkat + FCM token |
| GET | `/api/mobile/crab/tasks?date=` | `Api\CrabMobile::tasks` | daftar tugas (online) |
| GET | `/api/mobile/crab/history` | `Api\CrabMobile::history` | riwayat entri pekerja |

Setiap endpoint transaksi tunggal (`stocking`, `feeding`, dst.) menerima payload yang **sama** dengan item di `offline-sync`, sehingga satu service dipakai dua jalur.

### 5.3 Halaman web (owner/manager)

| Menu (fnd_menu) | Controller | Fitur |
|---|---|---|
| Beranda | `Crab\Dashboard` | KPI (terisi, SR, FCR, siap panen), peta box per rak, peringatan dini, kepatuhan tugas, tren bobot |
| Budidaya › Rak & Box | `Crab\Apartment` | CRUD rak, generate box massal |
| Budidaya › Batch | `Crab\Batch` | buat batch (wizard), alokasi box, aktivasi (buat gudang virtual), tutup batch |
| Budidaya › Cetak QR | `Crab\QrLabel` | pratinjau & PDF label per rak/batch |
| Stok › Penerimaan & Saldo | `Crab\Stock` | penerimaan pakan ke gudang (`RECEIPT`), saldo, adjustment |
| Catatan › Perlu Ditinjau | `Crab\SyncReview` | bentrok sinkron: Terima / Gabung / Tolak + alasan |
| Catatan › Foto Bukti | `Crab\Evidence` | galeri per tugas/rak/box, filter tanggal & pekerja |
| Catatan › Input Manual | `Crab\ManualEntry` | input web untuk tebar/bobot/air/mortalitas (F-23) |
| Analitik | `Crab\Analytics` | HPP, biaya, margin, laba per box/batch, unduh PDF/XLSX |
| Pengaturan | `Crab\Setting` | ambang air, SOP & jadwal, biaya (`crab_cost_details`) |
| Setup › User & Responsibility | `Setup\*` | akun, peran, `fnd_user_io`, penugasan rak |

### 5.4 Versi aplikasi & payload
- `fnd_mobile_app_versions` menyimpan `min_build_number` & `latest_build_number`. Build di bawah minimum → HTTP `426` + `error_code=APP_UPDATE_REQUIRED`; aplikasi menampilkan layar update **tanpa menghapus antrean**.
- Setiap transaksi membawa `schema_version`. Server menerima versi N dan N-1 minimal 30 hari (adapter di `SyncService`).
- Migrasi DB memakai pola *expand → contract*: kolom baru nullable dulu, kolom lama dihapus di rilis berikutnya.

## 6. Offline Sync

### 6.1 Prinsip

| Komponen | Desain |
|---|---|
| Local storage | SQLite (drift): data master + `sync_queue` status `PENDING` / `SYNCED` / `FAILED` / `CONFLICT` |
| Client Reference ID | UUID v7 per transaksi → `client_reference_id`; server `UNIQUE` → kirim ulang = `DUPLICATE` (sukses) |
| Rujukan antar entri offline | `cycle_client_ref`, `source_client_ref` → di-resolve server ke ID BIGINT |
| Sync queue | `workmanager` + pemicu saat koneksi kembali; tidak mengunci UI |
| Server validation | Server adalah sumber kebenaran untuk role, status batch, stok, box terisi, dokumen posted |
| Conflict handling | Konflik **disimpan** di `crab_sync_logs` (`CONFLICT`) untuk ditinjau owner; bukan ditolak lalu hilang |
| Evidence | Dikompres di HP, metadata dikirim dulu, berkas diunggah async |

### 6.2 Payload offline-sync
```json
{
  "device_id": "ANDROID-7f3a...",
  "app_build": 42,
  "transactions": [
    {
      "client_reference_id": "01938a6e-7c1b-7d2e-9a10-3f5c2b1e0a11",
      "endpoint": "/api/mobile/crab/stocking",
      "schema_version": 1,
      "captured_at": "2026-12-07 08:15:22",
      "payload": {
        "batch_header_id": 1001,
        "apartment_code": "AP-0123",
        "initial_weight_g": 182.5,
        "seed_grade": "FI",
        "seed_source": "Pengepul Muara"
      }
    }
  ]
}
```
Respons per item:
```json
{ "error_code": "200", "status": "success", "message": "OK",
  "data": { "results": [
    { "client_reference_id": "01938a6e-...", "sync_status": "POSTED", "target_id": 55231, "error_code": null }
  ], "sync_cursor": "2026-12-07T08:16:01.123" } }
```

### 6.3 Urutan pengiriman (satu-satunya versi resmi)
FIFO per perangkat, batch ≤ 50, satu transaksi DB per item:
```
stocking → transfer → weight_sample → mortality → harvest
→ stock_transfer → feeding → water_log → water_report
→ evidence_meta → task_line → task_complete
→ [terpisah, latar belakang] evidence/upload (berkas)
```
- Rujukan yang belum ada di server → `RETRY_LATER` (tidak dianggap gagal).
- `CONFLICT` tidak menghentikan antrean. Galat jaringan/5xx menghentikan antrean, retry dengan backoff 30 dtk → 2 mnt → 10 mnt → 30 mnt (+ jitter).
- `FAILED` (422, validasi permanen) ditampilkan ke pekerja dengan pesan yang bisa ditindaklanjuti.

### 6.4 Foto bukti: lokal + antrean GDrive

```mermaid
sequenceDiagram
    autonumber
    participant P as Pekerja
    participant M as Flutter
    participant API as CI4 API
    participant DB as PostgreSQL
    participant FS as Volume evidence
    participant J as spark crab:evidence-gdrive
    participant G as Google Drive
    P->>M: Ambil foto (offline OK)
    M->>M: kompres ≤1600px JPEG q70, hapus EXIF GPS, sha256, simpan lokal
    M->>M: antrean: evidence_meta → task_line → task_complete
    Note over M: Tombol Selesai aktif (foto lokal ada)
    M-->>API: (online) offline-sync [evidence_meta, task_line, task_complete]
    API->>DB: crab_evidences(upload_status=META_ONLY)
    API->>DB: task DONE, evidence_pending=true
    M->>API: POST evidence/upload (multipart, client_reference_id)
    API->>API: cek mime, ukuran, sha256
    API->>FS: simpan berkas
    API->>DB: upload_status=RECEIVED, gdrive_status=PENDING_GDRIVE, evidence_pending=false
    J->>DB: ambil PENDING_GDRIVE/RETRY (limit 20)
    J->>G: upload via Apps Script (folder per tambak/bulan)
    J->>DB: UPLOADED + gdrive_file_id/url, atau RETRY/FAILED (maks 5 percobaan)
```
- Server **menolak** `task_complete` untuk template `requires_photo` bila belum ada `crab_evidences` metadata untuk tugas itu.
- Berkas lokal di server **tetap disimpan** setelah terunggah ke GDrive (GDrive = arsip/cadangan); retensi lokal default 180 hari, lalu dibaca dari GDrive.
- Batasan Apps Script/Drive pribadi (kuota harian, ukuran) dipantau lewat `gdrive_status=FAILED`; untuk produksi disarankan **Shared Drive milik perusahaan** + service account, bukan Drive pribadi.

### 6.5 Akses evidence
`GET /crab/evidence/{id}/view` memeriksa `company_id/site_id` user, lalu menyajikan berkas lokal (atau redirect ke `gdrive_url` bila berkas lokal sudah dipangkas). Tidak ada URL publik ke folder `writable/`.

### 6.6 Matriks konflik

| Kasus | Deteksi | Hasil |
|---|---|---|
| Kirim ulang transaksi sama | `client_reference_id` sudah ada | `DUPLICATE` (sukses) |
| Tebar ke box yang sudah terisi | `ux_crab_cycle_active` | `CONFLICT: APARTMENT_OCCUPIED` |
| Pakan rak + tanggal sama dicatat 2× | `UNIQUE(feeding_header_id, rack_id)` | `CONFLICT: FEEDING_DUPLICATE` → owner: pilih salah satu / jumlahkan / tolak |
| Sub-tugas dicentang 2 pekerja | `UNIQUE(task, rack, step)` | `DUPLICATE` |
| Stok virtual tidak cukup | `mtl_onhand_quantities` | `CONFLICT: STOCK_INSUFFICIENT` (posting ditahan sampai owner memutuskan) |
| Batch sudah `CLOSED` | status batch | entri historis diterima + `sync_flag=LATE` bila `captured_at` sebelum close; selain itu `FAILED: BATCH_CLOSED` |
| Perangkat mengubah master | endpoint tidak tersedia | `FAILED` |
| Jam perangkat menyimpang > 10 menit | `clock_skew_sec` | diterima + `sync_flag=LATE` |

Resolusi owner tercatat di `crab_sync_logs.resolution*` dan `xxt_audit_trail`; efeknya dijalankan oleh service yang sama dengan posting normal.

### 6.7 Validasi lokal (Flutter)
Box kosong & bukan karantina untuk tebar; bobot 1–5000 g; rentang fisik air (suhu 0–45, salinitas 0–60, DO 0–20, pH 0–14); stok virtual cukup; tugas belum selesai. Aturan ini diduplikasi dari server dan diuji dengan fixture yang sama.

## 7. Scheduler (`php spark crab:*`)

| Command | Jadwal (WIB) | Fungsi |
|---|---|---|
| `crab:generate-tasks` | 00:05 harian | buat `crab_task_headers/lines` untuk batch aktif (idempoten) |
| `crab:mark-missed` | 23:55 harian | `PENDING` → `MISSED` |
| `crab:task-reminder` | tiap 15 menit | FCM untuk tugas lewat `due_time` + 30 menit |
| `crab:ready-harvest` | 00:10 harian | `GROWING` → `READY_HARVEST` |
| `crab:alert-refresh` | tiap 30 menit | air di luar ambang, SR < 90%, stok virtual menipis |
| `crab:kpi-refresh` | tiap jam + setelah posting | isi `crab_batch_kpi_cache` |
| `crab:evidence-gdrive` | tiap 10 menit | unggah evidence `PENDING_GDRIVE`/`RETRY` (`--limit=20 --max-attempts=5`) |
| `crab:sync-health` | 07:00 harian | antrean/foto belum masuk > 7 hari → notifikasi |
| `crab:report-export` | tiap menit | proses antrean ekspor PDF/XLSX & label QR |
| `crab:cleanup` | 03:00 harian | ekspor > 30 hari, token kedaluwarsa, evidence lokal > retensi (yang sudah `UPLOADED`) |

Command memakai lock (`pg_try_advisory_lock`) agar tidak berjalan ganda.

## 8. Keamanan

| Area | Kontrol |
|---|---|
| Transport | HTTPS wajib, HSTS, redirect HTTP→HTTPS (`HttpsRedirect` filter + nginx) |
| Token mobile | Token acak 32 byte, **disimpan sebagai hash** di `fnd_user_tokens` per perangkat dengan `expires_at` (30 hari sliding) dan `revoked_at`. Token **tidak** disimpan polos dan tidak dibatasi satu per user |
| Login | Rate limit nginx + lockout 15 menit setelah 10 gagal; password min 10 karakter |
| Otorisasi | `apiContext()` dari `fnd_user_io` di setiap request; `fnd_resp_role` per menu/aksi; semua query difilter `company_id/site_id` |
| Akun nonaktif | Semua token dicabut; entri dengan `captured_at` sebelum waktu nonaktif tetap diterima |
| SQL | Query builder / binding parameter; dilarang interpolasi string input ke SQL |
| Web | CSRF filter CI4, `SameSite=Lax`, CSP dasar (`ContentSecurityPolicy.php`), aset vendor lokal |
| Evidence | Validasi mime & ukuran, nama berkas acak, EXIF GPS dihapus di HP, akses lewat controller |
| Rahasia | `.env` & kredensial GDrive/FCM di luar repo (`credentials.example.json` hanya contoh) |
| Host | SSH key-only, non-root, `ufw` (80/443, SSH dibatasi), `unattended-upgrades`, fail2ban |
| Privasi (UU PDP) | Data pribadi minimum; folder GDrive milik perusahaan dengan akses terbatas |

## 9. Perhitungan KPI & HPP (`KpiService`)

Formula KPI dan HPP (1 ekor per box):

```text
Total Biaya Batch = Biaya Bibit (Σ crab_stockings.seed_unit_cost)
                  + Biaya Pakan Aktual (Σ crab_feeding_lines.total_cost, dari ledger gudang virtual)
                  + Biaya Tambahan (Σ crab_cost_details.actual_amount batch)
HPP per Ekor      = Total Biaya Batch / Ekor dipanen
HPP per Kg        = Total Biaya Batch / Total berat panen (kg)
FCR               = Total pakan (kg) / (Total berat panen + berat hidup terakhir − berat tebar) (kg)
SR                = (Ekor ditebar − Ekor mati) / Ekor ditebar × 100%
Mortality Rate    = Ekor mati / Ekor ditebar × 100%
Margin            = Revenue panen (POSTED) − Total Biaya Batch
Laba per Box      = revenue line − (bibit + pakan teralokasi + biaya tambahan / jumlah siklus)
Pakan teralokasi  = Σ harian (feed_qty rak / occupied_count rak) × unit_cost
```
Hasil disimpan di `crab_batch_kpi_cache` bersama `formula_version`; setiap angka di dashboard punya drill-down ke transaksi asal.

## 10. Status & Kontrol Dokumen

| Dokumen | Status | Aturan |
|---|---|---|
| Batch | `DRAFT` → `ACTIVE` → `HARVESTING` → `CLOSED` / `CANCELLED` | Tutup batch: tidak ada siklus aktif, stok virtual direkonsiliasi (sisa dikembalikan ke gudang) |
| Tebar, pakan, air, kematian, transfer | `POSTED` langsung dari mobile | koreksi = reversal oleh owner |
| Ambil pakan (stock transfer) | `POSTED` | koreksi = transfer balik |
| Panen | `DRAFT` (dari mobile) → `POSTED` (owner melengkapi harga) | posted = read-only |
| Biaya tambahan | `DRAFT` → `POSTED` | |

## 11. Backup & Pemulihan

| Item | Metode | Frekuensi | Retensi |
|---|---|---|---|
| PostgreSQL | `pg_dump -Fc` → restic terenkripsi → offsite (VPS lain / object storage / GDrive perusahaan) | harian 01:00 | 7 harian, 4 mingguan, 6 bulanan |
| Volume evidence | restic | harian 02:00 | idem (evidence juga sudah tersalin ke GDrive) |
| Konfigurasi | repo git + `.env` terenkripsi | per perubahan | – |

Target: RPO ≤ 24 jam, RTO ≤ 4 jam. Uji restore bulanan. Data yang belum tersinkron tetap aman di HP dan dikirim ulang setelah restore (idempoten).

## 12. Observability

| Sinyal | Alat | Alert |
|---|---|---|
| Uptime `/health` (cek DB + volume) | Uptime Kuma | down > 2 menit |
| Log aplikasi | CI4 Logger → `writable/logs` (volume) + rotasi | error baru (ringkasan harian) |
| Log container | `json-file` rotasi | – |
| Disk & RAM | node-exporter / skrip cron | disk > 80% |
| Sertifikat | Uptime Kuma | < 14 hari |
| Antrean GDrive | jumlah `FAILED`/`RETRY` | > 0 `FAILED` |
| Sinkron | konflik terbuka, antrean basi | konflik > 48 jam |

## 13. CI/CD & Lingkungan

| Lingkungan | Tempat | Data |
|---|---|---|
| dev | laptop: `docker compose up` (app + db + pgadmin) | seed |
| staging | VPS (compose project terpisah) | seed/anonim |
| prod | VPS produksi | nyata |

Pipeline (GitHub Actions / GitLab CI):
1. PR web: `composer validate`, `php -l`, PHPStan (level 5+), PHPUnit dengan service Postgres, `php spark migrate` ke DB kosong.
2. PR mobile: `flutter analyze`, `flutter test`.
3. Merge `main`: build image `crabhub-web:<sha>` → registry → deploy staging otomatis.
4. Rilis: tag `vX.Y.Z` → approval manual → `docker compose pull && up -d` (migrate dulu) → smoke test `/health`.
5. Rollback: deploy tag sebelumnya (migrasi expand-only sehingga aman).
6. Mobile: build APK/AAB (Android utama) → internal testing → Play Store; update `fnd_mobile_app_versions`.

## 14. Kinerja

| Target | Strategi |
|---|---|
| Ringkasan 360 box ≤ 2 dtk | satu query agregat + index; `crab_batch_kpi_cache` |
| Daftar tugas mobile ≤ 2 dtk | dibaca dari SQLite lokal |
| Label QR 360 ≤ 30 dtk | `crab:report-export` (async), dompdf per rak |
| Sinkron 500 transaksi | batch 50, transaksi DB per item |

## 15. Pengujian

| Level | Fokus |
|---|---|
| PHPUnit unit | `KpiService`, validasi, adapter `schema_version` |
| PHPUnit feature (DB) | otorisasi lintas tambak, idempotensi `client_reference_id`, setiap kasus §6.6, posting stok |
| Flutter unit/widget | validasi lokal, antrean, status sinkron |
| Flutter integration | mode pesawat → tebar → foto → selesai → online → tersinkron |
| UAT | skenario normal, error, offline, multi-role |

## 16. Definition of Done
- UI mobile/web mengikuti role access (`fnd_resp_role`).
- API terdokumentasi dan mengikuti format JSON standar.
- Tabel, constraint, index, dan sequence nomor dokumen tersedia via migration.
- Validasi stok, box terisi, status batch, dan HPP berjalan di server.
- Dashboard memakai transaksi real, bukan dummy.
- Offline sync tidak menyebabkan double posting.
- Evidence dapat dilihat kembali oleh owner/manager.
- Transaksi POSTED punya audit trail dan tidak bisa diedit bebas.
- Lulus UAT normal, error, offline, multi-role.


# BAGIAN 3: Entity Relationship Design (ERD)

ERD menetapkan struktur data, relasi, constraint, dan index yang menjadi dasar migration.

## 1. Konvensi

| Aturan | Detail |
|---|---|
| Penamaan | `snake_case`. Prefix modul: `fnd_` (fondasi/keamanan), `hr_` (organisasi), `mtl_` (item & stok), `crab_` (operasional CrabHub), `xxt_` (audit/kustom) |
| Dokumen | Pola **header/lines** untuk dokumen transaksi (`*_headers`, `*_lines`); tabel yang berpotensi multi-company diberi akhiran `_all` |
| Primary key transaksi | `BIGINT` dari sequence (`<tabel>_<kolom>_seq`) |
| Primary key fondasi | `VARCHAR` kode (mis. `user_id`, `company_id`, `site_id`, `warehouse_id`) |
| Idempotensi offline | Semua tabel yang ditulis dari mobile punya `client_reference_id VARCHAR(64) UNIQUE` (UUID v7 dari perangkat) |
| Relasi antar entri offline | Lewat `*_client_ref` (mis. `cycle_client_ref`) karena ID server belum diketahui saat offline; server me-resolve ke FK BIGINT saat posting |
| Konteks tenant | `company_id VARCHAR(10)`, `site_id VARCHAR(30)` (= tambak), `warehouse_id VARCHAR(30)` di setiap tabel transaksi |
| Nomor dokumen | `fnd_doc_sequences` → format `<PREFIX>/{YY}{SEQ}`, mis. `CRB/26000123` |
| Status dokumen | `document_status`: `DRAFT`, `SUBMITTED`, `APPROVED`, `POSTED`, `REJECTED`, `CANCELLED`, `CLOSED` |
| Kolom audit | `creation_date`, `created_by`, `last_update_date`, `last_updated_by` (+ `posted_by`, `posted_date` untuk dokumen) |
| Kolom offline | `device_id`, `captured_at` (waktu kejadian lapangan), `sync_flag` (`OK`/`LATE`/`CONFLICT`) |
| Waktu | `TIMESTAMP` disimpan dalam **Asia/Jakarta** (`app.timezone`). Tambak di luar WIB dicatat di `hr_organization_units.timezone` |
| Angka | Qty `NUMERIC(18,6)`, uang `NUMERIC(18,2)`, bobot gram `NUMERIC(10,2)`, kg `NUMERIC(18,4)` |
| Enum | `VARCHAR(30)` + `CHECK (... IN (...))`, bukan tipe ENUM Postgres |
| Hapus | Dokumen `POSTED` tidak di-UPDATE/DELETE; koreksi lewat **reversal/adjustment** |

## 2. Pemetaan Konsep

| Konsep CrabHub | Tabel |
|---|---|
| Perusahaan | `hr_organizations` |
| Tambak (lokasi) | `hr_organization_units` (`site_id`) |
| Gudang pakan tambak | `hr_organization_io` (`is_virtual_warehouse=false`) |
| Gudang virtual per batch | `hr_organization_io` (`is_virtual_warehouse=true`) |
| Rak | `crab_racks` |
| Apartemen/box | `crab_apartments` |
| Batch | `crab_batch_headers_all` |
| Satu kepiting dalam batch | `crab_cycles` |
| Ambil pakan dari gudang | `crab_stock_transfer_headers/lines` |
| Pakan harian per rak | `crab_feeding_headers/lines` |
| Kematian | `crab_mortalities` |
| Karantina | `crab_apartment_transfers` |
| Panen | `crab_harvest_headers/lines` |
| Foto bukti | `crab_evidences` |
| Biaya tambahan | `crab_cost_details` |
| Pengguna & peran | `fnd_user`, `fnd_responsibility`, `fnd_resp_groups`, `fnd_resp_role`, `fnd_menu`, `fnd_user_io` |

## 3. Diagram Relasi

Diagram dipecah per domain agar terbaca. Entitas yang muncul di lebih dari satu diagram (mis. `CRAB_BATCH_HEADERS_ALL`, `CRAB_RACKS`, `FND_USER`) adalah tabel yang sama.

### 3.1 Fondasi: organisasi, akses, item & stok

```mermaid
erDiagram
    direction LR
    HR_ORGANIZATIONS ||--o{ HR_ORGANIZATION_UNITS : "punya tambak"
    HR_ORGANIZATION_UNITS ||--o{ HR_ORGANIZATION_IO : "punya gudang"
    HR_ORGANIZATION_IO ||--o{ FND_USER_IO : "diakses"
    FND_USER ||--o{ FND_USER_IO : "akses"
    FND_USER ||--o{ FND_RESP_GROUPS : "punya peran"
    FND_RESPONSIBILITY ||--o{ FND_RESP_GROUPS : "dipakai"
    FND_RESPONSIBILITY ||--o{ FND_RESP_ROLE : "hak menu"
    FND_MENU ||--o{ FND_RESP_ROLE : "diatur"
    FND_USER ||--o{ FND_USER_TOKENS : "token perangkat"
    MTL_ITEMS_ALL ||--o{ MTL_ONHAND_QUANTITIES : "saldo"
    HR_ORGANIZATION_IO ||--o{ MTL_ONHAND_QUANTITIES : "menyimpan"
    MTL_ITEMS_ALL ||--o{ MTL_INVENTORY_TRANSACTIONS : "ledger"

    HR_ORGANIZATION_UNITS {
        varchar company_id PK
        varchar site_id PK
        varchar site_name
        varchar timezone
        jsonb water_thresholds
    }
    HR_ORGANIZATION_IO {
        varchar company_id PK
        varchar site_id PK
        varchar warehouse_id PK
        boolean is_virtual_warehouse
    }
    FND_USER {
        varchar user_id PK
        varchar user_name
        varchar user_password
        boolean is_active
    }
    FND_USER_TOKENS {
        bigint token_id PK
        varchar user_id FK
        varchar device_id
        varchar token_hash
        timestamp expires_at
    }
    MTL_ONHAND_QUANTITIES {
        varchar company_id PK
        varchar warehouse_id PK
        bigint item_id PK
        numeric item_quantities
        numeric item_cost
    }
```

### 3.2 Aset, batch, dan siklus kepiting

```mermaid
erDiagram
    direction LR
    HR_ORGANIZATION_UNITS ||--o{ CRAB_RACKS : "punya rak"
    CRAB_RACKS ||--o{ CRAB_APARTMENTS : "berisi"
    CRAB_RACKS ||--o{ CRAB_RACK_ASSIGNMENTS : "ditugaskan"
    FND_USER ||--o{ CRAB_RACK_ASSIGNMENTS : "penanggung jawab"
    HR_ORGANIZATION_UNITS ||--o{ CRAB_BATCH_HEADERS_ALL : "menjalankan"
    CRAB_BATCH_HEADERS_ALL ||--o{ CRAB_BATCH_APARTMENTS : "memakai"
    CRAB_APARTMENTS ||--o{ CRAB_BATCH_APARTMENTS : "dialokasikan"
    CRAB_BATCH_HEADERS_ALL ||--o{ CRAB_CYCLES : "berisi"
    CRAB_APARTMENTS ||--o{ CRAB_CYCLES : "ditempati"
    CRAB_CYCLES ||--|| CRAB_STOCKINGS : "dimulai"
    CRAB_CYCLES ||--o{ CRAB_APARTMENT_TRANSFERS : "dipindah"
    CRAB_CYCLES ||--o{ CRAB_WEIGHT_SAMPLES : "ditimbang"
    CRAB_CYCLES ||--o| CRAB_MORTALITIES : "mati"
    CRAB_CYCLES ||--o| CRAB_HARVEST_LINES : "dipanen"
    CRAB_HARVEST_HEADERS ||--o{ CRAB_HARVEST_LINES : "berisi"
    CRAB_BATCH_HEADERS_ALL ||--o{ CRAB_HARVEST_HEADERS : "panen"
    CRAB_QR_PRINT_HEADERS ||--o{ CRAB_QR_PRINT_LINES : "berisi"
    CRAB_APARTMENTS ||--o{ CRAB_QR_PRINT_LINES : "label"

    CRAB_RACKS {
        bigint rack_id PK
        varchar site_id
        varchar rack_code
        boolean is_quarantine
    }
    CRAB_APARTMENTS {
        bigint apartment_id PK
        bigint rack_id FK
        varchar apartment_code UK
        varchar apartment_status
    }
    CRAB_BATCH_HEADERS_ALL {
        bigint batch_header_id PK
        varchar batch_num UK
        varchar virtual_warehouse_id
        integer duration_days
        varchar document_status
    }
    CRAB_CYCLES {
        bigint cycle_id PK
        bigint batch_header_id FK
        bigint apartment_id FK
        varchar client_reference_id UK
        date expected_harvest_date
        varchar cycle_status
    }
    CRAB_STOCKINGS {
        bigint stocking_id PK
        bigint cycle_id FK
        numeric initial_weight_g
        numeric seed_unit_cost
    }
    CRAB_HARVEST_LINES {
        bigint harvest_line_id PK
        bigint cycle_id FK
        numeric weight_g
        varchar grade_code
    }
```

### 3.3 Operasional harian, stok pakan, bukti, dan sinkronisasi

```mermaid
erDiagram
    direction LR
    CRAB_TASK_TEMPLATES ||--o{ CRAB_TASK_HEADERS : "acuan"
    CRAB_BATCH_HEADERS_ALL ||--o{ CRAB_TASK_HEADERS : "menjadwalkan"
    CRAB_TASK_HEADERS ||--o{ CRAB_TASK_LINES : "sub-tugas"
    CRAB_RACKS ||--o{ CRAB_TASK_LINES : "per rak"
    CRAB_TASK_HEADERS ||--o{ CRAB_EVIDENCES : "bukti foto"
    CRAB_BATCH_HEADERS_ALL ||--o{ CRAB_STOCK_TRANSFER_HEADERS : "ambil pakan"
    CRAB_STOCK_TRANSFER_HEADERS ||--o{ CRAB_STOCK_TRANSFER_LINES : "berisi"
    CRAB_BATCH_HEADERS_ALL ||--o{ CRAB_FEEDING_HEADERS : "pakan harian"
    CRAB_FEEDING_HEADERS ||--o{ CRAB_FEEDING_LINES : "per rak"
    MTL_ITEMS_ALL ||--o{ CRAB_FEEDING_LINES : "jenis pakan"
    CRAB_BATCH_HEADERS_ALL ||--o{ CRAB_WATER_QUALITY_LOGS : "cek air"
    CRAB_BATCH_HEADERS_ALL ||--o{ CRAB_WATER_REPORTS : "laporan air"
    CRAB_BATCH_HEADERS_ALL ||--o{ CRAB_COST_DETAILS : "biaya"
    CRAB_BATCH_HEADERS_ALL ||--o| CRAB_BATCH_KPI_CACHE : "ringkasan"
    FND_USER ||--o{ CRAB_SYNC_LOGS : "mengirim"
    FND_USER ||--o{ CRAB_DEVICE_REGISTRATIONS : "memakai"
    FND_USER ||--o{ CRAB_NOTIFICATIONS : "menerima"

    CRAB_TASK_HEADERS {
        bigint task_header_id PK
        bigint batch_header_id FK
        date due_date
        varchar task_status
        boolean evidence_pending
    }
    CRAB_TASK_LINES {
        bigint task_line_id PK
        bigint task_header_id FK
        bigint rack_id FK
        varchar client_reference_id UK
    }
    CRAB_FEEDING_LINES {
        bigint feeding_line_id PK
        bigint rack_id FK
        bigint item_id FK
        numeric feed_qty
        integer occupied_count
    }
    CRAB_EVIDENCES {
        bigint evidence_id PK
        varchar source_doc_type
        bigint source_doc_id
        varchar gdrive_status
    }
    CRAB_SYNC_LOGS {
        bigint sync_log_id PK
        varchar client_reference_id UK
        varchar sync_status
        varchar resolution
    }
```

> `crab_evidences` bersifat polimorfik (`source_doc_type` + `source_doc_id`): selain tugas, juga dipakai untuk kematian, laporan air, panen, dan transfer karantina.

## 4. Tabel Fondasi

Hanya modul yang dipakai CrabHub; modul ERP lain (finance GL/AP/AR, procurement, HR attendance) tidak disertakan.

| Tabel | Kunci | Fungsi di CrabHub |
|---|---|---|
| `fnd_user` | `user_id VARCHAR(30)` | akun; `user_password` hash `password_hash()` (bcrypt/argon2id). **Kolom `token` tidak dipakai** (lihat `fnd_user_tokens`) |
| `fnd_user_tokens` *(baru)* | `token_id BIGINT` | token mobile per perangkat: `user_id`, `device_id`, `token_hash` (SHA-256), `expires_at`, `revoked_at`, `last_used_at` |
| `fnd_responsibility` | `responsibility_id` | `CRAB_OWNER`, `CRAB_MANAGER`, `CRAB_WORKER` |
| `fnd_resp_groups` | `id` | user ↔ responsibility |
| `fnd_menu` | `(app_id, menu_id, sub_menu_id)` | `app_id='CRAB'`; menu web & mobile (`form_type` `WEB`/`MOB`) |
| `fnd_resp_role` | `(responsibility_id, app_id, menu_id, sub_menu_id)` | `flag_read/insert/edit/delete` |
| `fnd_user_org`, `fnd_user_io` | `id` | akses user ke company/site/warehouse (isolasi tambak) |
| `fnd_doc_sequences` | `(company_id, site_id, warehouse_id, doc_seq_code, doc_seq_year)` | penomoran dokumen |
| `fnd_mobile_app_versions` | `app_version_id` | versi minimum/terbaru aplikasi Flutter |
| `fnd_mobile_app_version_check_logs` | `id` | log cek versi |
| `fnd_app_setting` | key | pengaturan global (mis. folder GDrive) |
| `hr_organizations` | `company_id` | perusahaan |
| `hr_organization_units` | `(company_id, site_id)` | **tambak**; tambah kolom `timezone` (default `Asia/Jakarta`), `water_thresholds JSONB`, `quarantine_min_ratio NUMERIC(4,3)` default 0.100 |
| `hr_organization_io` | `(company_id, site_id, warehouse_id)` | gudang fisik & gudang virtual batch |
| `mtl_units_of_measure`, `mtl_uom_classes` | `uom_code` | `KG`, `SAK`, `EKOR` |
| `mtl_items_all` | `item_id` | item: bibit kepiting (`item_category='SEED'`), pakan (`FEED`), kepiting panen (`FINISHED`) |
| `mtl_onhand_quantities` | `(company_id, warehouse_id, item_id)` | saldo stok & `item_cost` (rata-rata tertimbang) |
| `mtl_inventory_transactions` | `transaction_id` | ledger stok: `RECEIPT`, `CRAB_STOCK_TRANSFER`, `CRAB_FEED_USAGE`, `ADJUSTMENT`, `REVERSAL` |
| `mtl_item_costs_history` | – | histori biaya item |
| `xxt_audit_trail` | `audit_id` | jejak perubahan penting (append-only) |

## 5. Tabel Operasional CrabHub (`crab_*`)

Semua tabel di bawah juga memiliki `company_id`, `site_id`, dan kolom audit standar (§1), kecuali disebut lain.

### 5.1 Aset fisik

**`crab_racks`**: `UNIQUE(company_id, site_id, rack_code)`

| Kolom | Tipe | Keterangan |
|---|---|---|
| rack_id | BIGINT PK | |
| rack_code | VARCHAR(20) | `A`, `B`, `K` |
| rack_name | VARCHAR(100) | |
| is_quarantine | BOOLEAN | Rak Karantina |
| sort_order | INTEGER | |
| enabled_flag | BOOLEAN | |

**`crab_apartments`**: box fisik, dipakai ulang antar batch. `UNIQUE(company_id, apartment_code)`

| Kolom | Tipe | Keterangan |
|---|---|---|
| apartment_id | BIGINT PK | |
| rack_id | BIGINT FK | |
| apartment_code | VARCHAR(30) | isi QR (mis. `AP-0360`), tidak pernah berubah |
| apartment_number | VARCHAR(20) | label tertempel |
| apartment_status | VARCHAR(30) | `EMPTY`,`OCCUPIED`,`QUARANTINE`,`INACTIVE` (cache dari siklus aktif) |
| enabled_flag | BOOLEAN | |

**`crab_rack_assignments`**: `rack_id`, `user_id`, `start_date`, `end_date`. Partial unique `(rack_id, user_id) WHERE end_date IS NULL`.

### 5.2 Batch & siklus

**`crab_batch_headers_all`**: `UNIQUE(company_id, batch_num)`

| Kolom | Tipe | Keterangan |
|---|---|---|
| batch_header_id | BIGINT PK | |
| batch_num | VARCHAR(50) | dari `fnd_doc_sequences` (`CRB/{YY}{SEQ}`) |
| batch_name | VARCHAR(150) | |
| warehouse_id | VARCHAR(30) | gudang pakan fisik tambak |
| virtual_warehouse_id | VARCHAR(30) | gudang virtual batch (dibuat saat aktivasi) |
| apartment_target | INTEGER | default 360, `CHECK (BETWEEN 1 AND 9999)` |
| apartment_count | INTEGER | jumlah dialokasikan |
| duration_days | INTEGER | default 30, `CHECK (BETWEEN 1 AND 120)` |
| feed_time | TIME | jam pakan harian |
| water_check_weekday | SMALLINT | 1 = Senin |
| start_date / close_date | DATE | |
| document_status | VARCHAR(30) | `DRAFT`,`ACTIVE`,`HARVESTING`,`CLOSED`,`CANCELLED` |

**`crab_batch_apartments`**: PK `(batch_header_id, apartment_id)`. Validasi aktivasi: apartemen rak karantina ≥ `quarantine_min_ratio` × total. Satu apartemen hanya di satu batch `ACTIVE`/`HARVESTING`.

**`crab_cycles`**: 1 kepiting dari tebar sampai selesai

| Kolom | Tipe | Keterangan |
|---|---|---|
| cycle_id | BIGINT PK | |
| client_reference_id | VARCHAR(64) UK | = `client_reference_id` tebar; dipakai entri offline lain sebagai `cycle_client_ref` |
| batch_header_id | BIGINT FK | |
| apartment_id | BIGINT FK | apartemen **saat ini** |
| start_at | TIMESTAMP | waktu simpan tebar (`captured_at`) |
| duration_days | INTEGER | salinan dari batch |
| expected_harvest_date | DATE | `start_at::date + duration_days` |
| cycle_status | VARCHAR(30) | `GROWING`,`READY_HARVEST`,`HARVESTED`,`DEAD`,`CANCELLED` |
| end_at | TIMESTAMP | |

`CREATE UNIQUE INDEX ux_crab_cycle_active ON crab_cycles(apartment_id) WHERE cycle_status IN ('GROWING','READY_HARVEST');` → **1 kepiting per box**. Box yang kosong karena kematian boleh diisi lagi dalam batch yang sama (restock); restock membuat `crab_cycles` baru dengan `start_at` dan `expected_harvest_date` sendiri.

**`crab_stockings`**: `UNIQUE(cycle_id)`, `UNIQUE(client_reference_id)`

| Kolom | Tipe | Keterangan |
|---|---|---|
| stocking_id | BIGINT PK | |
| stocking_num | VARCHAR(50) | nomor dokumen |
| cycle_id, apartment_id, batch_header_id | BIGINT FK | |
| item_id | BIGINT FK | item bibit |
| initial_weight_g | NUMERIC(10,2) | `CHECK (> 0 AND < 5000)` |
| seed_grade | VARCHAR(10) | `FI`,`BS`,`STI` |
| seed_source | VARCHAR(150) | |
| seed_unit_cost | NUMERIC(18,2) | biaya bibit per ekor |
| qr_scanned | BOOLEAN | |
| document_status | VARCHAR(30) | `POSTED` (langsung) |

**`crab_apartment_transfers`**: `cycle_id`, `from_apartment_id`, `to_apartment_id`, `reason`, `captured_at`, `client_reference_id` UK, `cycle_client_ref`.

**`crab_weight_samples`**: 1 baris = 1 ekor; `cycle_id`, `batch_header_id`, `weight_g`, `captured_at`, `client_reference_id` UK, `cycle_client_ref`. `UNIQUE(cycle_id, (captured_at::date))`.

**`crab_mortalities`**: `UNIQUE(cycle_id)`; `cause`, `disposal_method`, `estimated_weight_g`, `captured_at`, `client_reference_id` UK, `cycle_client_ref`.

**`crab_harvest_headers`**: `harvest_num`, `batch_header_id`, `harvest_date`, `customer_name`, `driver_name`, `vehicle_no`, `total_qty`, `total_weight_kg`, `total_amount`, `document_status` (`DRAFT`→`POSTED`).
**`crab_harvest_lines`**: `UNIQUE(cycle_id)`; `harvest_header_id`, `line_num`, `cycle_id`, `apartment_id`, `weight_g`, `grade_code` (`FI`/`BS`/`STI`), `unit_price_per_kg`, `line_amount`, `client_reference_id` UK, `cycle_client_ref`.

> Mobile mengirim panen per ekor (line). Server mengelompokkan ke header `DRAFT` per batch per tanggal; owner melengkapi pembeli & harga lalu **POST**.

### 5.3 SOP & tugas

**`crab_task_templates`**: `template_code`, `title`, `description`, `category` (`FILTER`,`CLEANING`,`MORTALITY_CHECK`,`FEED_PREP`,`FEEDING`,`WATER_CHECK`,`CLOSING`,`HARVEST`,`OTHER`), `frequency` (`DAILY`,`WEEKLY`,`ONCE`), `due_time`, `requires_photo`, `subtask_scope` (`NONE`,`PER_RACK`,`CHECKLIST`), `checklist_items JSONB`, `enabled_flag`.

**`crab_task_headers`**: dibuat scheduler. `UNIQUE(batch_header_id, template_id, due_date)`

| Kolom | Tipe | Keterangan |
|---|---|---|
| task_header_id | BIGINT PK | |
| batch_header_id, template_id | BIGINT FK | |
| due_date / due_time | DATE / TIME | |
| assigned_to | VARCHAR(30) FK null | null = daftar bersama |
| task_status | VARCHAR(30) | `PENDING`,`IN_PROGRESS`,`DONE`,`MISSED` |
| evidence_pending | BOOLEAN | metadata foto ada, berkas belum diterima server |
| completed_at / completed_by | TIMESTAMP / VARCHAR(30) | |
| completion_client_ref | VARCHAR(64) UK null | idempotensi penyelesaian |

**`crab_task_lines`**: sub-tugas. `UNIQUE NULLS NOT DISTINCT (task_header_id, rack_id, step_key)`

| Kolom | Tipe | Keterangan |
|---|---|---|
| task_line_id | BIGINT PK | |
| task_header_id | BIGINT FK | |
| rack_id | BIGINT FK null | untuk `PER_RACK` |
| step_key | VARCHAR(50) null | untuk `CHECKLIST` |
| done_at / done_by | TIMESTAMP / VARCHAR(30) | |
| client_reference_id | VARCHAR(64) UK | |

### 5.4 Pakan & air

**`crab_stock_transfer_headers/lines`**: **pengambilan pakan dari gudang** (F-19). Header: `transfer_num`, `batch_header_id`, `source_warehouse_id`, `virtual_warehouse_id`, `transfer_date`, `document_status`, `total_qty`, `total_cost`, `client_reference_id` UK. Line: `item_id`, `uom_code`, `transfer_qty`, `source_available_qty`, `unit_cost`, `total_cost`. Posting → `mtl_inventory_transactions` (`CRAB_STOCK_TRANSFER`) + update `mtl_onhand_quantities` kedua gudang.

**`crab_feeding_headers`**: satu per batch per tanggal, dibuat server saat line pertama diterima. `UNIQUE(batch_header_id, feeding_date)`; `feeding_num`, `document_status`.
**`crab_feeding_lines`**: `UNIQUE(feeding_header_id, rack_id)`

| Kolom | Tipe | Keterangan |
|---|---|---|
| feeding_line_id | BIGINT PK | |
| feeding_header_id, rack_id, item_id | BIGINT FK | |
| feed_qty | NUMERIC(18,6) | kg, total rak |
| unit_cost / total_cost | NUMERIC(18,6) | dari `mtl_onhand_quantities.item_cost` gudang virtual saat posting |
| occupied_count | INTEGER | snapshot box terisi di rak saat itu |
| captured_at | TIMESTAMP | |
| client_reference_id | VARCHAR(64) UK | |

Posting line → `mtl_inventory_transactions` (`CRAB_FEED_USAGE`, dari gudang virtual). Stok virtual tidak boleh minus.

**`crab_water_quality_logs`**: `UNIQUE(batch_header_id, rack_id, iso_week)`; `temperature_c`, `salinity_ppt`, `dissolved_oxygen`, `ph` (null), `is_out_of_range`, `action_advice`, `iso_week VARCHAR(8)`, `captured_at`, `client_reference_id` UK.

**`crab_water_reports`**: `batch_header_id`, `rack_id`, `issue`, `note`, `report_status` (`OPEN`,`ACKNOWLEDGED`,`RESOLVED`), `acknowledged_by/at`, `captured_at`, `client_reference_id` UK.

### 5.5 Bukti foto

**`crab_evidences`**

| Kolom | Tipe | Keterangan |
|---|---|---|
| evidence_id | BIGINT PK | |
| client_reference_id | VARCHAR(64) UK | |
| source_doc_type | VARCHAR(30) | `TASK`,`MORTALITY`,`WATER_REPORT`,`HARVEST`,`TRANSFER` |
| source_doc_id | BIGINT null | di-resolve server |
| source_client_ref | VARCHAR(64) null | rujukan offline |
| evidence_type | VARCHAR(30) | `PHOTO` |
| original_file_name, stored_file_name | VARCHAR(255) | |
| local_path | VARCHAR(500) | `writable/uploads/crab_evidence/{company}/{site}/{yyyy}/{mm}/{file}` |
| mime_type | VARCHAR(100) | `image/jpeg` |
| original_size_bytes, stored_size_bytes | BIGINT | |
| sha256 | VARCHAR(64) | integritas |
| upload_status | VARCHAR(30) | `META_ONLY`,`RECEIVED` (berkas sampai di server) |
| gdrive_status | VARCHAR(30) | `PENDING_GDRIVE`,`RETRY`,`UPLOADED`,`FAILED` |
| gdrive_file_id, gdrive_url | VARCHAR | |
| gdrive_attempt_count | INTEGER | |
| gdrive_last_attempt_at, gdrive_uploaded_at | TIMESTAMP | |
| gdrive_error | TEXT | |
| captured_at | TIMESTAMP | |

### 5.6 Biaya, KPI, laporan, label

**`crab_cost_details`**: `batch_header_id` (null = biaya umum tambak), `cost_category` (`OPERATIONAL`,`LABOR`,`UTILITY`,`TRANSPORT`,`OTHER`), `estimated_amount`, `actual_amount`, `cost_date`, `remarks`, `receipt_evidence_id`. Biaya **bibit** dan **pakan** tidak dicatat di sini (dari `crab_stockings` dan ledger stok).

**`crab_batch_kpi_cache`**: `batch_header_id` PK, `stocked_qty`, `dead_qty`, `harvested_qty`, `alive_qty`, `sr_pct`, `fcr`, `total_feed_kg`, `seed_cost`, `feed_cost`, `other_cost`, `total_cost`, `revenue`, `margin`, `hpp_per_head`, `hpp_per_kg`, `payload JSONB`, `formula_version`, `refreshed_at`.

**`crab_qr_print_headers/lines`**: header `print_num`, `batch_header_id`/`rack_id` filter, `format` (`PDF`,`PNG`), `file_path`, `print_status`; line `apartment_id`, `qr_payload` (`https://<domain>/a/{apartment_code}`).

**`crab_report_exports`**: `report_type`, `batch_header_id`, `period_from/to`, `format` (`PDF`,`XLSX`), `file_path`, `export_status`.

### 5.7 Sinkronisasi & notifikasi

**`crab_sync_logs`**: satu baris per transaksi offline yang diterima

| Kolom | Tipe | Keterangan |
|---|---|---|
| sync_log_id | BIGINT PK | |
| client_reference_id | VARCHAR(64) UK | kunci idempoten |
| device_id, user_id | VARCHAR | |
| endpoint | VARCHAR(150) | mis. `/api/mobile/crab/stocking` |
| schema_version | SMALLINT | versi payload |
| payload | JSONB | apa adanya |
| captured_at, received_at | TIMESTAMP | |
| sync_status | VARCHAR(30) | `POSTED`,`DUPLICATE`,`CONFLICT`,`FAILED`,`RETRY_LATER` |
| error_code, message | VARCHAR/TEXT | |
| target_table, target_id | VARCHAR / BIGINT | |
| resolution | VARCHAR(30) null | `ACCEPTED`,`MERGED`,`REJECTED` |
| resolved_by / resolved_at / resolution_note | | |

**`crab_device_registrations`**: `device_id` UK, `user_id`, `platform`, `app_version`, `build_number`, `fcm_token`, `last_sync_at`, `clock_skew_sec`.

**`crab_notifications`**: `user_id`, `notif_type` (`TASK_REMINDER`,`WATER_ALERT`,`SR_ALERT`,`SYNC_CONFLICT`,`READY_HARVEST`,`EVIDENCE_PENDING`,`SYSTEM`), `title`, `message`, `ref_doc_type`, `ref_doc_id`, `is_read`, `push_status`.

## 6. Index Utama

```sql
CREATE INDEX idx_crab_batch_status   ON crab_batch_headers_all(company_id, site_id, document_status);
CREATE INDEX idx_crab_apt_rack       ON crab_apartments(rack_id, apartment_status);
CREATE INDEX idx_crab_cycle_batch    ON crab_cycles(batch_header_id, cycle_status);
CREATE INDEX idx_crab_cycle_harvest  ON crab_cycles(expected_harvest_date) WHERE cycle_status = 'GROWING';
CREATE INDEX idx_crab_task_due       ON crab_task_headers(company_id, site_id, due_date, task_status);
CREATE INDEX idx_crab_feed_batch     ON crab_feeding_headers(batch_header_id, feeding_date);
CREATE INDEX idx_crab_water_batch    ON crab_water_quality_logs(batch_header_id, rack_id, captured_at);
CREATE INDEX idx_crab_evd_source     ON crab_evidences(source_doc_type, source_doc_id);
CREATE INDEX idx_crab_evd_gdrive     ON crab_evidences(gdrive_status) WHERE gdrive_status IN ('PENDING_GDRIVE','RETRY');
CREATE INDEX idx_crab_sync_conflict  ON crab_sync_logs(company_id, sync_status) WHERE sync_status = 'CONFLICT' AND resolution IS NULL;
CREATE INDEX idx_mtl_trx_doc         ON mtl_inventory_transactions(source_doc_type, source_doc_id, transaction_date);
```

## 7. Status Siklus Kepiting

```mermaid
stateDiagram-v2
    [*] --> GROWING: tebar (scan + timbang + simpan)
    GROWING --> GROWING: pindah ke/dari karantina
    GROWING --> READY_HARVEST: scheduler, hari >= duration_days
    GROWING --> DEAD: catat kematian
    READY_HARVEST --> HARVESTED: panen
    READY_HARVEST --> DEAD
    GROWING --> CANCELLED: reversal oleh owner
    HARVESTED --> [*]
    DEAD --> [*]
    CANCELLED --> [*]
```

## 8. Subset Data di Perangkat (Flutter, SQLite/drift)

| Tabel lokal | Sumber | Retensi |
|---|---|---|
| `racks`, `apartments`, `batch_apartments`, `task_templates`, `items` (pakan), ambang air | `GET /api/mobile/crab/bootstrap` | diperbarui setiap online |
| `cycles` aktif | bootstrap/delta | diperbarui setiap online |
| `task_headers` + `task_lines` (hari ini + 3 hari) | bootstrap/delta | 7 hari ke belakang |
| `stock_virtual` (saldo pakan gudang virtual batch) | bootstrap/delta | diperbarui setiap online |
| `sync_queue` (client_reference_id, endpoint, payload, status `PENDING`/`SYNCED`/`FAILED`/`CONFLICT`, attempts, last_error) | lokal | `SYNCED` dipangkas setelah 14 hari |
| `evidence_files` (client_reference_id, path, sha256, upload_status) | lokal | dihapus setelah server `RECEIVED`; paling lambat 30 hari |

## 9. Riwayat Perubahan (v0.2 → v1.0)

| v0.2 | v1.0 | Alasan |
|---|---|---|
| PK `uuid` v7 | PK `BIGINT` sequence + `client_reference_id` UK | ID dokumen berurutan; idempotensi lewat `client_reference_id` |
| `farms`, `users`, `farm_members` | `hr_organization_units`, `fnd_user`, `fnd_responsibility`/`fnd_resp_groups`/`fnd_user_io` | struktur organisasi & akses baku |
| `feed_types`, `feed_stock_movements` | `mtl_items_all`, `mtl_onhand_quantities`, `mtl_inventory_transactions` + gudang virtual batch | stok lewat ledger & gudang virtual batch |
| `feeding_logs` | `crab_feeding_headers/lines` | pola header/lines |
| `harvests` | `crab_harvest_headers/lines` | pola header/lines |
| `task_photos` (object storage) | `crab_evidences` (lokal + antrean GDrive) | foto disimpan lokal, diarsipkan ke GDrive |
| `expenses` | `crab_cost_details` | biaya tambahan per batch |
| `batch_metrics` | `crab_batch_kpi_cache` | ringkasan KPI ter-cache |
| `sync_events` | `crab_sync_logs` | penamaan |
| `audit_logs` | `xxt_audit_trail` | tabel audit fondasi |
| `timestamptz` UTC | `TIMESTAMP` Asia/Jakarta | operasional di WIB |
| ENUM Postgres | `VARCHAR` + `CHECK` | mudah ditambah nilai tanpa migrasi tipe |


# Lampiran A: Hasil Review & Keputusan

Ringkasan review atas PRD v0.1, keputusan owner, dan penetapan stack final. Kode temuan (R-xx, S-xx) dan keputusan (D-x) dirujuk dari bagian-bagian sebelumnya. Temuan A.1–A.3 ditulis terhadap stack v0.1 (Next.js/Expo/MinIO); status akhirnya setelah penetapan stack final ada di A.6.2, dan semuanya sudah tercermin di Bagian 1–3.

## Ringkasan

PRD ini sudah kuat dari sisi produk: masalahnya jelas, tujuannya terukur, alur offline-first dipikirkan sampai ke idempotensi, dan stack self-hosted-nya realistis untuk tim kecil. Masalah utamanya ada tiga:

1. **Satu dokumen menampung tiga level**: kebutuhan produk, desain teknis, dan skema data. Akibatnya aturan yang sama ditulis ulang di beberapa tempat dan mulai saling bertentangan (urutan sinkronisasi ditulis 3 versi, aturan foto wajib 2 versi).
2. **Model data belum mengikuti cara kerja lapangan.** Pakan, cek air, dan tugas dikerjakan **per rak/batch**, tetapi tabelnya dikaitkan ke `cycle_id`, yang berarti **per apartemen**. Ini akan merusak perhitungan FCR/HPP dan unique constraint.
3. **Sisi operasional (DevOps) masih tipis**: tidak ada scheduler, CI/CD, staging, target ketersediaan, backup offsite, atau monitoring. Komponen object storage (MinIO) juga sudah tidak dirilis lagi sebagai image resmi.

Status setiap temuan: **[DITERAPKAN]** sudah diperbaiki di PRD/LLD/ERD baru, **[KEPUTUSAN]** butuh keputusan owner/PO sebelum final.

---

## A.1 Temuan Kritis (blocking development)

### R-01 · Foto wajib, mode offline, dan urutan sinkronisasi saling bertentangan
- §4.6 langkah 4: tombol **Selesai** tetap aktif offline karena foto dinilai dari berkas lokal.
- §5.3: validasi foto wajib **ditegakkan di server**.
- §6.3: `tasks.completed_at` hanya diisi bila foto sudah ada, **tetapi** urutan sinkron mengirim `task` **sebelum** `photo`.

**Dampak:** setiap tugas berfoto yang diselesaikan offline akan **ditolak server**, karena fotonya belum tiba saat status tugas dikirim. Ini kasus paling umum di tambak.
**Rekomendasi [DITERAPKAN di LLD §6]:** pisahkan *metadata* foto dari *berkas* foto. Urutan sinkron: `task_photo (metadata + sha256)` → `task_completion` → unggah berkas (latar belakang). Server menerima penyelesaian bila metadata foto ada. Tugas berstatus `done` dengan penanda `evidence_pending` sampai berkas terkonfirmasi, dan owner melihat badge "foto menyusul".

### R-02 · Level data salah: pakan, air, dan tugas per rak tetapi dikaitkan ke siklus per apartemen
- `feeding_logs`, `water_quality_logs`, `tasks` memakai `cycle_id`. Satu `culture_cycle` = **satu kepiting di satu apartemen**, sedangkan pakan dicatat **per rak** (F-05), cek air **per rak** (F-04), dan tugas **per batch** (tabel `tasks`).
- Unique key `UNIQUE (cycle_id, rack_label, fed_at::date)` jadi tidak bermakna: satu rak berisi puluhan siklus.

**Rekomendasi [DITERAPKAN di ERD]:** tabel `racks` sebagai entitas, lalu log per rak memakai `batch_id + rack_id`. Biaya pakan per box dihitung saat agregasi dengan *snapshot jumlah box terisi* (`occupied_count`) yang disimpan saat pencatatan.

### R-03 · Apartemen itu aset fisik atau milik batch?
- `crab_apartments.batch_id` + `code UNIQUE` global berarti apartemen milik satu batch.
- §4.5: setelah panen, apartemen "kembali kosong dan siap dipakai **batch berikutnya**". Berarti box dipakai ulang.

**Dampak:** jika apartemen milik batch, setiap batch baru harus membuat ulang 360 apartemen dan **mencetak ulang 360 QR**, padahal QR fisik sudah menempel di box.
**Rekomendasi [KEPUTUSAN, opsi B diterapkan di ERD]:**
- A: apartemen per batch (QR dicetak ulang setiap batch).
- **B (disarankan):** apartemen = aset fisik tingkat tambak (`farm → rack → apartment`), dan batch memakai apartemen lewat `batch_apartments`. QR cukup dicetak sekali.

### R-04 · Stok pakan tidak punya tabel
F-19 menyebut "stok berkurang otomatis" dan "tidak boleh melebihi stok", tetapi tidak ada tabel stok, penerimaan pakan, maupun master jenis pakan. `feed_type` berupa teks bebas.
**Rekomendasi [DITERAPKAN di ERD]:** `feed_types` + `feed_stock_movements` (ledger masuk/keluar/penyesuaian). Stok = Σ ledger. Ledger ini juga menjadi sumber biaya pakan, sehingga tidak tercatat dua kali di `expenses` (lihat R-15).

### R-05 · Scheduled job tidak punya tempat berjalan
PRD mengandalkan scheduled job untuk siap panen hari ke-N, pengingat tugas, peringatan SR/air, dan pembuatan tugas harian. Compose hanya berisi `nginx, certbot, web, postgres, minio`, dan Next.js tidak punya cron bawaan. Job `migrate` disebut tetapi tidak termasuk dalam daftar 5 service.
**Rekomendasi [DITERAPKAN di LLD §4]:** tambah service `worker` (Node, image yang sama dengan `web`, entrypoint berbeda) dengan job queue berbasis Postgres (pg-boss/graphile-worker), sehingga tidak perlu Redis. Tambah service `migrate` (one-shot, `depends_on: condition: service_completed_successfully`).

### R-06 · MinIO Community Edition sudah tidak didistribusikan sebagai image
Image resmi `minio/minio` untuk community edition dihentikan pada Oktober 2025, dan repositorinya masuk *maintenance mode* pada Desember 2025: tidak ada fitur baru dan patch keamanan diputuskan per kasus. Memakai image pihak ketiga atau build sendiri memindahkan beban patch ke tim.
**Rekomendasi [KEPUTUSAN, default di LLD]:** tetap memakai **API S3** di kode (agar portabel), tetapi ganti backend menjadi salah satu dari:
- **Garage** atau **SeaweedFS** (open source, aktif, S3-compatible), atau
- object storage S3 murah (mis. Cloudflare R2/IDCloudHost/Biznet), bila NFR "tanpa layanan cloud" boleh dilonggarkan untuk storage.

### R-07 · Fase 1 (web) memantau data yang baru ada di Fase 2
Fitur 4 (Pantau Budidaya: tren bobot, peringatan dini, SR) dijadwalkan di Fase 1, tetapi semua inputnya (tebar, bobot, air, mortalitas) hanya bisa dicatat lewat mobile di Fase 2. Fase 1 akan dirilis dengan dashboard kosong.
**Rekomendasi [KEPUTUSAN]:** pilih salah satu: (a) Fase 1 menyediakan **input manual di web** untuk tebar, bobot, air, dan mortalitas (sekaligus berguna sebagai fallback), atau (b) Fase 1 hanya berisi master data + QR, dan "Pantau Budidaya" dipindah ke rilis bersama Fase 2.

### R-08 · Tidak ada strategi versi API untuk klien offline
Aplikasi mobile yang offline berhari-hari bisa mengirim payload dengan **skema lama** setelah server di-deploy versi baru. PRD tidak mengatur versi API, versi payload, atau versi minimum aplikasi.
**Rekomendasi [DITERAPKAN di LLD §5.4]:** prefix `/api/v1`, `schema_version` di setiap entri outbox, header `X-App-Version`, endpoint `GET /api/v1/meta/min-app-version`, dan aturan bahwa server tetap menerima N-1 versi payload minimal 30 hari.

---

## A.2 Temuan Tinggi

| ID | Temuan | Rekomendasi | Status |
|---|---|---|---|
| R-09 | ER diagram §6.2: `FARMS \|\|--o{ USERS "dimiliki"` terbalik (FK ada di `farms.owner_id`). `water_reports` & `feed_withdrawals` tidak ada di diagram. Relasi `BATCHES→CULTURE_CYCLES`, `BATCHES→TASKS`, `CRAB_APARTMENTS→STOCKINGS/WEIGHT/MORTALITY/HARVEST` hilang. | ERD baru digambar ulang lengkap. Kepemilikan cukup lewat `farm_members.role='owner'`, sehingga `farms.owner_id` dihapus agar tidak ada dua sumber kebenaran. | DITERAPKAN |
| R-10 | Multi-tenant lemah: banyak tabel transaksi tanpa `farm_id`, sehingga otorisasi harus join berlapis dan rawan bocor antar tambak. `batches.code` & `crab_apartments.code` unik **global**, sehingga dua tambak tidak bisa memakai kode `AP-0001`. | `farm_id` NOT NULL di semua tabel tenant + `UNIQUE(farm_id, code)`. Pertimbangkan Postgres RLS sebagai lapisan kedua. | DITERAPKAN |
| R-11 | F-02 berbunyi "tugas **hanya** bisa selesai jika foto dilampirkan", sedangkan F-20/Fitur 8 menyebut foto wajib **hanya** untuk filter, cleaning, kasih pakan. | F-02 diubah: foto wajib bila `task_templates.requires_photo = true`. | DITERAPKAN |
| R-12 | Urutan sinkronisasi ditulis 3 versi berbeda (Fitur 10, §4.6, §6.3). Enum `sync_outbox.entity` tidak memuat `water_report`, `feed_withdrawal`, `subtask`. | Satu urutan baku di LLD §6.3; enum dilengkapi. | DITERAPKAN |
| R-13 | Resolusi bentrok oleh owner (terima/gabung/tolak) "tercatat di `sync_outbox`", tetapi tabel itu tidak punya kolom keputusan. | Tambah `resolution`, `resolved_by`, `resolved_at`, `resolution_note`. Tabel server diganti nama jadi `sync_events`, karena *outbox* adalah konsep di sisi perangkat. | DITERAPKAN |
| R-14 | "Hari ke-30" ditulis hardcode di §4.4 dan §6.3 (`start_date + 30 hari`), padahal `duration_days` bisa diubah per batch (F-15). | Semua rujukan memakai `duration_days`. | DITERAPKAN |
| R-15 | Rumus keuangan belum bisa diimplementasikan: (a) HPP memakai Σ expenses **per siklus**, padahal hampir semua biaya ada di level batch/tambak, dan aturan alokasinya tidak ada; (b) SR per apartemen bernilai biner (0/1); (c) `weight_samples.sample_count/min/max` tidak bermakna untuk 1 ekor per apartemen; (d) pakan bisa terhitung dua kali (pengambilan gudang + `expenses` kategori `feed`). | Aturan alokasi eksplisit di PRD §8 dan LLD §8: biaya batch dibagi rata per apartemen yang pernah terisi, pakan dari ledger stok × harga rata-rata, dan SR dihitung per batch/rak. | DITERAPKAN (aturan alokasi = KEPUTUSAN) |
| R-16 | Kepiting sakit dipindah ke Rak Karantina, tetapi perpindahan tidak dimodelkan; siklus terikat ke `apartment_id`. | Tabel `apartment_transfers`; siklus mengikuti kepiting, bukan box. | DITERAPKAN |
| R-17 | Backup hanya `pg_dump` harian di disk **VPS yang sama**: tidak ada offsite, enkripsi, uji restore, maupun target RPO/RTO. Satu VPS = single point of failure. | LLD §11: backup terenkripsi offsite (restic), RPO ≤ 24 jam (≤ 1 jam dengan WAL archiving bila perlu), RTO ≤ 4 jam, uji restore bulanan. | DITERAPKAN (target = KEPUTUSAN) |
| R-18 | Keamanan belum terdefinisi: rate limiting login, masa berlaku sesi, penyimpanan token di HP, kebijakan password, masa berlaku presigned URL, metadata GPS (EXIF) di foto, kepatuhan **UU PDP No. 27/2022** (nama, nomor HP, foto pekerja). | LLD §10. | DITERAPKAN |
| R-19 | Monitoring hanya healthcheck + log. Tidak ada metrik, alert, rotasi log (risiko disk penuh), atau pemantauan sertifikat dan disk. | LLD §12: Uptime Kuma + node-exporter/cAdvisor (opsional Prometheus/Grafana), rotasi log `json-file`, alert disk > 80%. | DITERAPKAN |
| R-20 | Tidak ada CI/CD, registry image, lingkungan staging, strategi rilis, maupun rollback. | LLD §13: GitHub Actions → GHCR → deploy dengan tag image immutable; staging di VPS yang sama/terpisah; rollback = deploy tag sebelumnya. Migrasi wajib *expand–contract*. | DITERAPKAN |

## A.3 Temuan Sedang / Rendah

| ID | Temuan | Rekomendasi |
|---|---|---|
| R-21 | Enum role memuat `manager`, tetapi F-09 hanya mendefinisikan 2 peran. Hak akses manager tidak jelas. | Matriks RBAC di PRD §5 (manager = owner tanpa keuangan & tanpa kelola akun). **KEPUTUSAN** |
| R-22 | Diagram §5.1 menulis "Web Dashboard & **Mobile** (Owner)", sedangkan spec desktop menyebut aplikasi mobile owner di luar cakupan. | Owner = web responsif saja di MVP. |
| R-23 | Pengingat tugas (F-11) memakai push. Di lokasi tanpa sinyal push tidak sampai. | Tambah **notifikasi lokal** terjadwal di perangkat (expo-notifications) dari data tugas yang sudah diunduh. |
| R-24 | Expo Push bergantung pada layanan Expo + FCM/APNs, jadi tidak sepenuhnya "tanpa layanan cloud". | Terima sebagai pengecualian yang tercatat di NFR (gratis, bukan per-request berbayar). |
| R-25 | "SQLite untuk dev lokal tanpa Docker", padahal skema memakai fitur khusus Postgres (partial unique index, `jsonb`, `date_trunc`). Drizzle tidak bisa memakai satu skema untuk kedua dialek. | Dev **wajib** Postgres via `docker compose -f compose.dev.yml`. SQLite hanya untuk `expo-sqlite` di perangkat. |
| R-26 | Zona waktu tidak disebut. Batas "hari" untuk tugas harian, `fed_at::date`, dan `date_trunc('week')` bergantung pada TZ server. | Simpan `timestamptz` (UTC). `farms.timezone` (default `Asia/Jakarta`) dipakai untuk batas hari/minggu. Minggu = ISO (Senin). |
| R-27 | Inkonsistensi kecil: F-20 tertulis sebelum F-19; §4.1 langkah 2 menyebut tugas "lengkap dengan nomor apartemen", padahal tugas per batch/rak; sequence §5.2 hanya skenario online. | Dirapikan; LLD punya sequence online dan offline. |
| R-28 | Requirement belum punya acceptance criteria. NFR tidak memuat target ketersediaan (uptime). KPI tidak punya baseline. | AC ditambahkan di PRD; target uptime 99,5% bulanan sebagai usulan. **KEPUTUSAN** |
| R-29 | "Dibaca otomatis bila timbangan digital terhubung" tidak punya scope (Bluetooth? model apa?). | Pindah ke *Out of scope MVP / backlog*. |
| R-30 | Tidak ada kolom audit `updated_at`, `created_by`, `deleted_at`, maupun tabel audit log, padahal NFR menuntut data auditable. | Kolom standar + tabel `audit_logs` (ERD). |
| R-31 | Status apartemen `harvested` vs "kembali kosong". Setelah kematian di tengah batch, apakah box boleh diisi ulang? | Status apartemen: `empty`, `occupied`, `quarantine`, `inactive`. "Siap panen"/"dipanen" adalah status **siklus**. Restock di tengah batch = **KEPUTUSAN** (default: boleh, siklus baru dengan `start_at` sendiri). |
| R-32 | `crab_apartments.capacity` selalu 1, jadi kolomnya redundan. | Dihapus; aturan 1 ekor ditegakkan oleh partial unique index siklus aktif. |
| R-33 | `tasks.completed_subtasks` berupa `jsonb`. Dua pekerja yang offline mencentang rak berbeda akan saling menimpa saat sinkron. | Tabel `task_subtasks` (satu baris per rak/langkah) sehingga merge alami & idempoten. |
| R-34 | Diagram §5.2: foto diunggah *melalui* API ke storage. Ini membebani Next.js dan butuh `client_max_body_size` 25 MB. | Presigned PUT langsung ke object storage, kompresi di HP (≤ 1600 px, ~300 KB). |

---

## A.4 Keputusan Owner/PO (final, 07 Desember 2026)

| # | Pertanyaan | Keputusan |
|---|---|---|
| D-1 (R-03) | Apartemen = aset fisik dipakai ulang antar batch? | **Ya**, box dipakai ulang (opsi B) |
| D-2 (R-06) | Penyimpanan foto | **Diputuskan:** volume lokal + antrean Google Drive |
| D-3 (R-07) | Fase 1 menyertakan input manual di web? | **Ya**, input manual web (tebar, bobot, air, mortalitas) |
| D-4 (R-15) | Aturan alokasi biaya operasional ke apartemen | **Rata** per box yang pernah terisi di batch |
| D-5 (R-17/28) | Target uptime, RPO, RTO | **99,5% · 24 jam · 4 jam** |
| D-6 (R-21) | Hak akses peran `manager` | **Semua menu owner kecuali Keuangan & Kelola Akun** |
| D-7 (R-31) | Boleh restock box kosong di tengah batch? | **Boleh** (siklus baru) |

## A.5 Hal yang Sudah Baik (dipertahankan)
- Offline-first dengan ID UUID v7 dari perangkat dan upsert idempoten.
- Aturan konflik "master menang di server, data lapangan di-merge & ditinjau, tidak ditimpa diam-diam".
- `captured_at` vs `synced_at`, serta deteksi jam perangkat menyimpang.
- Perhitungan terpusat di server dan paket rumus bersama di monorepo.
- Konfigurasi nginx dan `.env` diperlakukan sebagai kode; `.env.example` disediakan.
- Pembagian fase web → mobile dengan alasan yang jelas.

---

## A.6 Adendum 07-12-2026: Penetapan Stack Final

Atas arahan owner, stack CrabHub ditetapkan ulang agar sesuai dengan keahlian tim dan standar internal PT 104 Grup.

### A.6.1 Perubahan stack

| Lapisan | Sebelumnya (v0.1) | Final (v1.0) |
|---|---|---|
| Mobile | Expo (React Native) | **Flutter** |
| Web + API | Next.js App Router + Route Handlers | **CodeIgniter 4** (PHP 8.2): REST API + Views |
| UI web | Tailwind + shadcn/ui | **Bootstrap + jQuery + DataTables + SweetAlert2** |
| Auth | Better Auth | `fnd_user` + responsibility/menu + token Bearer per perangkat |
| ORM/migrasi | Drizzle | CI4 Query Builder + **CI4 Migrations** |
| DB | PostgreSQL 16 | PostgreSQL 16 (tetap) |
| Foto | MinIO | **volume lokal + antrean Google Drive** (`spark` command) |
| Job | (tidak ada) | **`php spark crab:*`** via scheduler container |
| Push | Expo Push | **Firebase Cloud Messaging** |
| Proxy/Deploy | Nginx + Certbot + Docker Compose | tetap |

### A.6.2 Status temuan setelah penetapan stack

| ID | Status baru |
|---|---|
| R-05 (scheduler) | Selesai: service `scheduler` menjalankan `php spark crab:*` |
| R-06 (MinIO) | Selesai: MinIO tidak dipakai; foto di volume lokal + arsip GDrive (D-2 diputuskan) |
| R-08 (versi API) | Selesai: `fnd_mobile_app_versions` + `schema_version` |
| R-25 (SQLite vs Postgres di Drizzle) | Tidak relevan lagi |
| R-34 (presigned URL) | Diganti upload multipart ke API, foto dikompres di HP |
| Lainnya | Tetap berlaku dan sudah tercermin di PRD/LLD/ERD v1.0 |

### A.6.3 Standar keamanan & kualitas tambahan

Ditetapkan bersama penetapan stack agar pola umum yang rawan pada aplikasi CodeIgniter tidak terbawa ke CrabHub.

| ID | Standar | Penerapan |
|---|---|---|
| S-01 | Token mobile tidak boleh disimpan polos atau dibatasi satu per user, dan wajib punya masa berlaku. | `fnd_user_tokens`: hash SHA-256, per perangkat, `expires_at`, `revoked_at` |
| S-02 | Compose dev (Postgres/pgAdmin terbuka, password default, bind-mount source, tag `latest`) tidak boleh dipakai di server. | `docker-compose.prod.yml` terpisah (LLD §4.1) |
| S-03 | Respons error wajib membawa kode bisnis dan HTTP status yang sesuai. | `error_code` = kode bisnis, bukan `"200"` |
| S-04 | Offline sync wajib idempoten sejak rilis pertama. | `client_reference_id` UNIQUE + `crab_sync_logs` |
| S-05 | Skema database wajib lewat migrasi berversi. | CI4 Migrations; SQL init hanya untuk dev |
| S-06 | Library front-end tidak boleh memakai versi dengan kerentanan yang diketahui. | jQuery ≥ 3.7, aset vendor lokal |
| S-07 | Versi dependency wajib dikunci. | Pin minor version + `composer.lock` di repo |
| S-08 | Arsip foto tidak boleh di Drive pribadi. | Shared Drive perusahaan; berkas lokal tetap sumber utama |
| S-09 | Session web harus tahan restart/scale. | `DatabaseHandler` |

### A.6.4 Keputusan tambahan (final, 07 Desember 2026)

| # | Pertanyaan | Keputusan |
|---|---|---|
| D-8 | State management Flutter | **Riverpod** |
| D-9 | Platform mobile MVP | **Android saja**; iOS setelah MVP |


# Lampiran B: Rekomendasi Langkah Berikutnya

| No | Action Item | Owner | Output |
|---:|---|---|---|
| 1 | Tanda tangan persetujuan dokumen v1.0 | Manajemen PT 104 Grup + Product Owner | Baseline resmi |
| 2 | Scaffolding repo `crabhub-web-cms` (CI4) dan `crabhub-mobile` (Flutter) sesuai Bagian 2 §3, termasuk `.env.example`, Docker Compose dev & prod | Tech Lead + DevOps | Repo siap dikembangkan |
| 3 | Migration fondasi (`fnd_*`, `hr_*`, `mtl_*`) + tabel `crab_*` sesuai Bagian 3, beserta seeder menu & responsibility | Backend Lead | `php spark migrate` berjalan di DB kosong |
| 4 | Kontrak API mobile final (contoh payload & kode error) dari Bagian 2 §5–6 | Backend Lead + Mobile Lead | Spesifikasi API |
| 5 | Siapkan Shared Drive perusahaan, Apps Script/service account, dan project Firebase | DevOps + Owner | Kredensial tersimpan aman di server |
| 6 | Siapkan VPS produksi & staging, domain, TLS, backup offsite, Uptime Kuma | DevOps | Runbook server, backup, alert |
| 7 | Backlog sprint per fase (Fase 1 web → Fase 2 mobile → Fase 3 analitik) | Product Owner + Tech Lead | Backlog berprioritas |
| 8 | Skenario UAT per persona (owner, manager, pekerja), termasuk mode offline | QA + Pekerja tambak | Skrip UAT & hasil yang diharapkan |
| 9 | Cetak dan tempel QR untuk seluruh box di tambak pilot | Owner + Pekerja | Box siap dipindai |

---

**Dokumen selesai.** Versi 1.0 Final ini menjadi baseline PRD, LLD, dan ERD CrabHub untuk PT 104 Grup.
