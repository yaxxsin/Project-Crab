# CrabHub — Dashboard Owner (Desktop)

Prototipe interaktif dashboard owner/manajer, dibangun dari [`../../prd.md`](../../prd.md)
dan spesifikasi `docs/superpowers/specs/2026-11-03-owner-desktop-dashboard-design.md`.
Statis (HTML/CSS/JS), tanpa framework, tanpa backend. Semua angka adalah **data contoh**.

## Menjalankan

```bash
cd design
python -m http.server 8123
```

Buka <http://127.0.0.1:8123/desktop/>. Gunakan server lokal (bukan `file://`) agar CSS/JS relatif termuat.

## Menu

| Menu | Isi |
| --- | --- |
| **Beranda** | KPI (terisi, SR, FCR, siap panen), peta carapace (jumlah box mengikuti batch, tombol Tambah box), peringatan dini, kepatuhan tugas, tren bobot. Klik titik peta → drawer detail apartemen. |
| **Budidaya** | Daftar batch, wizard **Buat batch**, tabel apartemen (filter rak/status, urut bobot/hari), pratinjau **Cetak QR** per rak. |
| **Analitik** | HPP per ekor, total biaya, margin, laba; donat rincian biaya; FCR & SR mingguan; tabel laba per apartemen; tombol Unduh PDF/Excel (toast). |
| **Catatan** | Tab *Perlu ditinjau* (Terima / Gabungkan / Tolak + alasan), *Foto bukti* (filter pekerja & tanggal), *Aktivitas* (status sinkronisasi). |
| **Profil** | Profil tambak, ambang kualitas air & SOP, tabel pekerja (tambah, nonaktifkan, rak tanggung jawab). |

Top bar: pemilih batch, pencarian kode apartemen (Enter), notifikasi. Sidebar: sakelar tema terang/gelap.

## Struktur

```
desktop/
  index.html        kerangka + sprite ikon
  css/              base, shell, dan satu berkas per menu (token dari ../shared/tokens.css)
  js/data.js        CH.data, CH.fmt (data contoh)
  js/core.js        CH.router, CH.theme, CH.ui (toast, drawer, modal, wireTabs)
  js/charts.js      CH.charts (grafik garis, donat, sparkline SVG)
  js/<menu>.js      CH.pages.<menu>
```

Fungsi validasi yang bisa diuji dari konsol: `validateBatchForm`, `profitOf`, `resolveConflict`, `validateThresholds`.

## Batasan

- Tombol aksi hanya menampilkan toast; data tidak disimpan (kecuali di memori halaman).
- Dirancang untuk ≥1280px; di <1100px sidebar menciut jadi ikon. Tidak ada layout HP — gunakan `../mobile/`.
- Tidak ada login, halaman error, atau notifikasi push.
