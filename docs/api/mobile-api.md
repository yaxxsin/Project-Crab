# Kontrak API Mobile CrabHub (Fase 2)

Pegangan untuk aplikasi Flutter pekerja. Sumber kebenaran: kode di `crabhub-web-cms` (branch `feat/mobile-api`) dan
`docs/superpowers/specs/2026-12-17-api-mobile-design.md`. Semua contoh respons di dokumen ini diambil dari alur penuh
yang dijalankan di dev pada 17 Des 2026 (bukan dikarang); daftar panjang dipotong dengan `…`.

- Basis URL: `{server}/api/mobile/crab/`
- Semua waktu **WIB** (`Asia/Jakarta`), format `YYYY-MM-DD HH:MM:SS`, tanpa zona.
- Body request JSON (`Content-Type: application/json`), kecuali unggah foto (`multipart/form-data`).

## 1. Header

| Header | Wajib | Isi |
|---|---|---|
| `Authorization` | semua kecuali `login` dan `app-version/check` | `Bearer <token>` dari `login` |
| `X-Device-Id` | ya | ID perangkat tetap (maks. 100 karakter); token terikat ke perangkat ini |
| `X-App-Build` | ya | nomor build aplikasi (angka); di bawah `min_build` → 426 |
| `X-Device-Time` | disarankan | jam perangkat saat request dikirim; dipakai menghitung selisih jam (lihat §6) |

## 2. Format respons

Selalu `{error_code, status, message, data}`. Sukses: `error_code` = `"200"`, `status` = `"success"`.
Gagal: `error_code` = kode huruf (mis. `TOKEN_INVALID`), `status` = `"error"`, status HTTP sesuai, `message` siap
ditampilkan ke pekerja (Bahasa Indonesia).

```json
{"error_code": "TOKEN_INVALID", "status": "error", "message": "Sesi berakhir. Silakan masuk lagi.", "data": []}
```

Catatan tipe: di `bootstrap`, `changes` dan `tasks`, kolom ID dan angka dari database dikirim sebagai **string**
(`"task_header_id": "3"`); boolean sudah `true/false`. `target_id` hasil sinkron berupa angka. Aplikasi sebaiknya
mem-parse ID sebagai string atau mengonversi dengan aman.

## 3. Endpoint

| Method | Path | Gunanya |
|---|---|---|
| POST | `login` | `{email, password, device_id}` → token perangkat (berlaku 30 hari) |
| GET/POST | `app-version/check` | build minimum & terbaru |
| POST | `logout` | cabut token perangkat ini |
| GET | `legal-context` | tambak, perusahaan, akun pekerja |
| POST | `device` | `{platform, app_version, build_number, fcm_token}` registrasi perangkat & token push |
| GET | `bootstrap` | snapshot lengkap untuk offline + `sync_cursor` |
| GET | `changes?since=<sync_cursor>` | delta sejak cursor terakhir |
| GET | `apartment/{kode}` | detail box hasil pindai QR: rak, siklus aktif, 5 bobot terakhir |
| GET | `tasks?date=YYYY-MM-DD` | tugas hari itu + sub-tugas |
| GET | `history?page=1&per_page=50` | status entri yang pernah dikirim user ini (maks. 200/halaman) |
| POST | `offline-sync` | antrean offline, maks. 50 item per kiriman |
| POST | `stocking`, `transfer`, `weight-sample`, `mortality`, `harvest`, `stock-transfer`, `feeding`, `water-log`, `water-report`, `task-line`, `task-complete`, `evidence/meta` | satu transaksi; aturan sama persis dengan item `offline-sync` |
| POST | `evidence/upload` | berkas foto (multipart) |

### login

```json
// POST login  {"email": "rudi@muarasari.id", "password": "…", "device_id": "FLOW-DEVICE-01"}
{"error_code": "200", "status": "success", "message": "Berhasil masuk.",
 "data": {"token": "<token 64 heks>", "expires_at": "2027-01-16 14:55:14",
          "user": {"user_id": "RUDI", "name": "Rudi Hartono", "role": "worker", "farm": "Muara Sari"}}}
```

Kode gagal: `VALIDATION` 422, `INVALID_CREDENTIALS` 401, `ACCOUNT_LOCKED` 429 (10 kali salah → kunci 15 menit),
`ACCOUNT_DISABLED` 403, `NO_ACCESS` 403 (akun belum terhubung ke tambak), `NO_MOBILE_ACCESS` 403 (akun tanpa menu mobile, mis. owner).

### app-version/check

```json
{"error_code": "200", "status": "success", "message": "OK",
 "data": {"min_build": 0, "latest_build": 0, "latest_version": null, "download_url": null, "update_required": false}}
```

### bootstrap / changes

`bootstrap` berisi: `racks`, `apartments`, `batches`, `batch_apartments`, `cycles`, `task_templates`, `tasks`
(hari ini s.d. +3 hari, dengan `lines`), `stock_virtual` (stok gudang virtual batch), `items`, `water_thresholds`,
`my_racks` (rak penugasan pekerja), `sync_cursor`. Di dev: 5 rak, 360 box, 290 siklus, 24 tugas.

```json
{"racks": [{"rack_id": "1", "rack_code": "A", "rack_name": "Rak A", "is_quarantine": false, "sort_order": "10", "capacity": "90", "enabled_flag": true}, …],
 "apartments": [{"apartment_id": "2", "rack_id": "1", "apartment_code": "AP-0002", "apartment_number": "0002", "apartment_status": "EMPTY", "enabled_flag": true}, …],
 "batches": [{"batch_header_id": "2", "batch_num": "CRB/26000002", "batch_name": "Batch November 2026", "virtual_warehouse_id": "VB-26000002",
              "duration_days": "30", "feed_time": "06:00:00", "water_check_weekday": "1", "start_date": "2026-11-30", "close_date": null, "document_status": "ACTIVE"}],
 "cycles": [{"cycle_id": "1", "client_reference_id": "9276ce83-…", "batch_header_id": "2", "apartment_id": "1", "start_at": "2026-11-30 08:46:00",
             "expected_harvest_date": "2026-12-30", "cycle_status": "GROWING"}, …],
 "water_thresholds": {"doMin": 4, "salMax": 30, "salMin": 15, "tempMax": 32, "tempMin": 26},
 "sync_cursor": "2026-12-17 14:55:15", …}
```

`changes?since=` memakai kunci yang sama tetapi hanya baris yang berubah sejak cursor (termasuk baris nonaktif dan
siklus yang sudah selesai, supaya HP bisa menghapusnya dari cache). Khusus `tasks`: delta berisi **semua** tugas untuk
setiap tanggal yang punya perubahan, jadi HP mengganti seluruh daftar tugas tanggal itu (tugas yang dihapus karena
owner mengubah jadwal batch ikut hilang). Simpan `sync_cursor` baru setiap kali sukses.
`since` salah format → 422 `VALIDATION`.

### tasks

```json
{"tasks": [{"task_header_id": "3", "batch_header_id": "2", "template_code": "FEEDING", "title": "Kasih pakan", "requires_photo": true,
            "subtask_scope": "PER_RACK", "due_date": "2026-12-17", "due_time": "06:00:00", "task_status": "PENDING",
            "evidence_pending": false, "is_mine": true,
            "lines": [{"task_line_id": "16", "rack_code": "A", "step_key": null, "done_at": null, "done_by": null}, …]}, …]}
```

`subtask_scope`: `PER_RACK` (satu sub-tugas per rak, dicentang dengan `rack_code`) atau `CHECKLIST` (dicentang dengan
`step_key`). `is_mine` = tugas di rak penugasan pekerja; semua pekerja tambak boleh mengerjakan tugas mana pun.
`task_status`: `PENDING`, `IN_PROGRESS`, `DONE`, `MISSED`. Tugas `MISSED` tetap boleh diselesaikan; statusnya jadi `DONE` dan tercatat terlambat (`sync_flag` `LATE`).

### history

```json
{"page": 1, "per_page": 3, "entries": [{"client_reference_id": "flow-70aef8-task_complete", "kind": "task_complete",
  "captured_at": "2026-12-17 14:55:15", "sync_status": "POSTED", "error_code": null, "message": null, "resolution": null, "resolved_at": null}, …]}
```

`resolution` terisi setelah owner/manajer memutuskan entri `CONFLICT`: `ACCEPTED`, `MERGED`, atau `REJECTED`.

## 4. offline-sync

Request: `{"transactions": [item, …]}`, maks. 50 item (lebih → 422 `BATCH_TOO_LARGE`). Server memproses berurutan
menurut jenis (tebar sebelum timbang/kematian/panen, ambil pakan sebelum kasih pakan, meta foto setelah dokumennya),
lalu sesuai urutan kiriman. Tiap item berdiri sendiri: satu item gagal tidak membatalkan item lain.

```json
{"client_reference_id": "flow-70aef8-stocking", "endpoint": "/api/mobile/crab/stocking", "schema_version": 1,
 "captured_at": "2026-12-17 14:55:15", "payload": {"apartment_code": "AP-0002", "initial_weight_g": 115, "seed_grade": "FI", "qr_scanned": true}}
```

- `client_reference_id`: UUID buatan HP, unik selamanya, maks. 64 karakter. Kunci anti-dobel.
- `endpoint`: path endpoint tunggal yang setara (lihat §3).
- `schema_version`: `1`.
- `captured_at`: waktu kejadian di HP (bukan waktu kirim).

Respons: `{"results": [...], "sync_cursor": "…"}`, satu hasil per item dengan urutan sama seperti request:

```json
{"client_reference_id": "flow-70aef8-stocking", "sync_status": "POSTED", "target_id": 311, "error_code": null, "message": null}
{"client_reference_id": "flow-70aef8-water_log", "sync_status": "FAILED", "target_id": null, "error_code": "WATER_CHECK_EXISTS", "message": "Cek air Rak D minggu ini sudah dicatat."}
```

Endpoint tunggal mengembalikan satu hasil yang sama: `POSTED`/`DUPLICATE` → HTTP 200 dengan
`data {client_reference_id, sync_status, target_id}`; status lain → HTTP sesuai `http` hasil, dengan `error_code` & `message`.

```json
// POST stocking (kiriman ulang)
{"error_code": "200", "status": "success", "message": "Sudah tersimpan sebelumnya.",
 "data": {"client_reference_id": "flow-70aef8-stocking", "sync_status": "DUPLICATE", "target_id": 311}}
```

### Apa yang dilakukan HP untuk tiap status

| `sync_status` | Arti | Tindakan HP |
|---|---|---|
| `POSTED` | tersimpan | tandai tersinkron, simpan `target_id` |
| `DUPLICATE` | sudah tersimpan dari kiriman sebelumnya (atau diterima/digabung owner) | tandai tersinkron |
| `CONFLICT` | bentrok dengan data lain; menunggu keputusan owner/manajer di web | tandai "perlu ditinjau", **jangan kirim ulang**; pantau lewat `history` |
| `FAILED` | ditolak aturan atau validasi (termasuk `REJECTED` oleh owner) | tampilkan `message`; jangan kirim ulang tanpa perubahan |
| `RETRY_LATER` | belum bisa diproses (rujukan belum ada, server sibuk) | kirim ulang dengan backoff 30 dtk → 2 mnt → 10 mnt → 30 mnt (+ jitter acak) |

Kiriman ulang item yang sudah punya hasil final selalu mengembalikan hasil yang sama (dicatat di `crab_sync_logs`).
`RETRY_LATER` tidak dicatat.

### Payload per jenis

| Jenis (`endpoint`) | Payload | Catatan |
|---|---|---|
| `stocking` | `apartment_code`, `initial_weight_g`, `seed_grade?` (FI/BS/STI), `seed_source?`, `batch_header_id?`, `qr_scanned?` | batch ditentukan dari box; harga bibit dari batch |
| `transfer` | `cycle_client_ref` atau `apartment_code`, `to_apartment_code`, `reason?` | hanya produksi ↔ karantina |
| `weight-sample` | `cycle_client_ref` atau `apartment_code`, `weight_g` | satu per kepiting per hari |
| `mortality` | `cycle_client_ref` atau `apartment_code`, `cause`, `estimated_weight_g?`, `disposal_method?`, `note?` | menutup siklus, box kosong |
| `harvest` | `cycle_client_ref` atau `apartment_code`, `weight_g`, `grade_code` (FI/BS/STI) | masuk panen DRAFT per batch per tanggal |
| `stock-transfer` | `batch_header_id`, `lines: [{item_id, qty}]` (1–20 baris, qty 0,001–10.000) | gudang tambak → gudang virtual batch |
| `feeding` | `batch_header_id`, `rack_code`, `item_id`, `qty_kg` (0,001–1.000) | satu per rak per hari |
| `water-log` | `rack_code`, `temperature_c` (0–45), `salinity_ppt` (0–60), `dissolved_oxygen` (0–20), `ph?` (0–14), `batch_header_id?` | satu per rak per minggu ISO; di luar ambang → notifikasi manajer |
| `water-report` | `rack_code`, `issue`, `note?`, `batch_header_id?` | notifikasi owner & manajer |
| `task-line` | `task_header_id`, `rack_code` **atau** `step_key` | centang sub-tugas; idempoten |
| `task-complete` | `task_header_id` | semua sub-tugas wajib tercentang; foto wajib bila `requires_photo` |
| `evidence/meta` | `source_doc_type` (TASK/MORTALITY/WATER_REPORT/HARVEST/TRANSFER), `source_doc_id` **atau** `source_client_ref`, `original_file_name`, `sha256` (64 heks kecil), `size_bytes` (≤ 2.097.152), `mime_type` (`image/jpeg`) | TASK wajib `source_doc_id`; berkasnya dikirim belakangan lewat `evidence/upload` |

`cycle_client_ref` = `client_reference_id` tebar yang membuat siklus itu. Bila tebarnya belum diproses server →
`RETRY_LATER`; bila tebarnya ditolak/gagal → `FAILED` `PARENT_REJECTED`/`PARENT_FAILED`.

### Kode error per jenis

| Kode | HTTP | Status | Muncul di |
|---|---|---|---|
| `VALIDATION` | 422 | FAILED | semua (field wajib, format, rentang; `message` menyebut field-nya) |
| `UNKNOWN_ENDPOINT` | 422 | FAILED | `endpoint` tidak dikenal |
| `FORBIDDEN` | 403 | FAILED | akun tanpa hak menu untuk jenis itu |
| `APARTMENT_NOT_FOUND` | 404 | FAILED | stocking, transfer, weight-sample, mortality, harvest |
| `APARTMENT_OCCUPIED` | 409 | **CONFLICT** | stocking, transfer (box tujuan terisi) |
| `APARTMENT_EMPTY` / `CYCLE_ENDED` | 422 | FAILED | weight-sample, mortality, harvest, transfer |
| `NOT_IN_BATCH` | 422 | FAILED | stocking, transfer (box bukan bagian batch berjalan) |
| `QUARANTINE_BOX` / `QUARANTINE_ONLY` | 422 | FAILED | stocking / transfer |
| `DATE_BEFORE_BATCH` / `DATE_BEFORE_STOCKING` | 422 | FAILED | stocking / entri siklus |
| `WEIGHT_EXISTS` | 409 | FAILED | weight-sample |
| `PARENT_REJECTED` / `PARENT_FAILED` | 422 | FAILED | entri yang merujuk `cycle_client_ref` / `source_client_ref` |
| `BATCH_NOT_FOUND` | 404 | FAILED | entri dengan `batch_header_id` |
| `BATCH_CLOSED` | 409 | **CONFLICT** | entri yang menggerakkan stok/populasi bertanggal ≤ tanggal tutup batch (entri lain → disimpan bertanda `LATE`); bertanggal setelah tutup → FAILED 422 |
| `ITEM_NOT_FOUND` | 404 | FAILED | stock-transfer, feeding |
| `STOCK_INSUFFICIENT` | 409 | **CONFLICT** | stock-transfer, feeding |
| `FEEDING_DUPLICATE` | 409 | **CONFLICT** | feeding (rak sudah diberi pakan hari itu) |
| `WATER_CHECK_EXISTS` | 409 | FAILED | water-log |
| `TASK_NOT_FOUND` / `TASK_LINE_NOT_FOUND` | 404 | FAILED | task-line, task-complete, evidence/meta |
| `SUBTASKS_INCOMPLETE` | 422 | FAILED | task-complete |
| `PHOTO_REQUIRED` | 422 | FAILED | task-complete (tugas wajib foto tanpa meta foto) |
| `EVIDENCE_SOURCE_NOT_FOUND` | 404 | FAILED | evidence/meta |
| `REJECTED` | 422 | FAILED | kiriman ulang entri yang ditolak owner |
| `RETRY_LATER` | 409 | RETRY_LATER | rujukan (`cycle_client_ref`/`source_client_ref`) belum ada |
| `SERVER_BUSY` | 503 | RETRY_LATER | galat server tak terduga; item ini dan sisa kiriman |
| `BATCH_TOO_LARGE` | 422 | — | `offline-sync` > 50 item (seluruh kiriman ditolak) |

Kode umum semua endpoint terlindungi: `TOKEN_INVALID` 401 (token salah/kedaluwarsa/dicabut, atau akun dinonaktifkan →
minta login ulang; antrean offline tetap disimpan), `APP_UPDATE_REQUIRED` 426 (minta update; antrean tetap aman).

## 5. Foto bukti

1. Ambil foto, kompres ke JPEG ≤ 2 MB, hitung `sha256` atas byte berkas final.
2. Kirim **meta dulu** sebagai item `evidence/meta` di antrean (bisa offline, ikut `offline-sync`). Untuk foto tugas,
   kirim meta **sebelum** `task-complete` agar tidak kena `PHOTO_REQUIRED`; tugas lalu selesai dengan
   `evidence_pending = true` sampai berkasnya masuk.
3. Kirim **berkas belakangan** saat ada sinyal (sebaiknya Wi-Fi):

```
POST evidence/upload   multipart: client_reference_id=<ref meta>, file=<berkas JPEG>
```

```json
{"error_code": "200", "status": "success", "message": "Foto diterima.", "data": {"evidence_id": 1, "upload_status": "RECEIVED"}}
```

Kode gagal: `EVIDENCE_META_MISSING` 404 (meta belum sampai; ulang setelah sync), `VALIDATION` 422 (tanpa berkas),
`EVIDENCE_TOO_LARGE` 422, `EVIDENCE_TYPE` 422 (bukan JPEG menurut isi berkas), `EVIDENCE_HASH_MISMATCH` 422
(isi tidak cocok dengan `sha256` di meta; foto tidak disimpan). Unggah ulang untuk meta yang sudah `RECEIVED` selalu
dijawab sukses tanpa menyimpan apa pun lagi, jadi aman diulang setelah putus sinyal. Hapus berkas lokal hanya setelah
respons sukses.

## 6. Waktu & sinkron

- `captured_at` lebih dari 10 menit di depan jam server, atau sebelum tahun 2000 → `FAILED` `VALIDATION` (periksa jam HP).
- Payload berisi karakter NUL (`\u0000`) → `FAILED` `VALIDATION`.
- Selisih `X-Device-Time` dengan jam server > 10 menit → entri tetap disimpan dengan tanda `LATE` dan selisihnya
  dicatat di registrasi perangkat.
- Minggu cek air = minggu ISO dari `captured_at`; tanggal pakan/panen/timbang = tanggal dari `captured_at`.
- Setelah `offline-sync` atau `bootstrap`, simpan `sync_cursor`; tarik delta dengan `changes?since=<cursor>`.
  Delta sengaja tumpang tindih 1 detik, jadi baris yang sama bisa datang dua kali: lakukan upsert per ID.

## 7. Notifikasi push

`POST device` menyimpan `fcm_token`. Server mengirim push untuk `TASK_REMINDER` (tugas lewat 30 menit dari jamnya,
ke pekerja), `WATER_ALERT`, `SYNC_CONFLICT`, `READY_HARVEST` dan stok pakan menipis (ke owner/manajer). Data push:
`{type, ref_doc_type, ref_doc_id}`. **Saat ini driver push = `log`** (tidak ke FCM sungguhan; lihat §8).

## 8. Belum aktif (menunggu izin owner)

- Service `scheduler` di `docker-compose.prod.yml` (di dev sudah jalan: tugas harian, tugas terlewat, siap panen,
  pengingat tugas, stok menipis, arsip foto).
- Kredensial FCM dan Google Drive asli, lalu driver `fcm` (config `crab.pushDriver`) dan driver arsip Google Drive
  (config `crab.archiveDriver`); sekarang keduanya `log`.
- Rate limit nginx untuk `POST api/mobile/crab/login` (aplikasi sudah mengunci akun 15 menit setelah 10 kali salah).
