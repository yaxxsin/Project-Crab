# Plan Implementasi — Endpoint Server Mobile CrabHub (Fase 2 produk, sisi server)

> **Untuk agen pelaksana:** WAJIB memakai superpowers:subagent-driven-development atau superpowers:executing-plans, task demi task.
> Langkah memakai checkbox (`- [ ]`).

**Tujuan:** semua endpoint `/api/mobile/crab/*` (LLD §5.2) dengan mesin `offline-sync`, penjadwal tugas, dan halaman Catatan web nyata,
sehingga aplikasi Flutter nanti tinggal dibangun di atas kontrak yang sudah teruji.

**Arsitektur:** controller `Api\*` tipis → `SyncService` yang memegang idempotensi, urutan, dan pencatatan `crab_sync_logs` →
satu *handler* per jenis transaksi yang memakai service `Crab\*` yang sama dengan input manual web. Endpoint tunggal = `SyncService`
dengan satu item. Penjadwal = perintah `php spark crab:*`.

**Stack:** CodeIgniter 4.5 (PHP 8.2), PostgreSQL 16, PHPUnit 10, Docker Compose dev.

**Spec:** `docs/superpowers/specs/2026-12-17-api-mobile-design.md` (disetujui 17-12-2026). Baca bersama `prd.md` LLD §5–§8 dan ERD §4–§7.

Penomoran fase melanjutkan `2026-12-07-web-backend-plan.md` (Fase 5–9): plan ini Fase 10–21.

## Batasan global

- Respons: `{error_code, status, message, data}`; sukses `error_code "200"`; error = kode `UPPER_SNAKE` + HTTP 400/401/403/404/409/422/426/429/500.
- `declare(strict_types=1)` di file baru, PSR-12, type hint penuh; logika di `app/Services`, controller tipis.
- SQL hanya Query Builder / binding parameter. Semua query difilter `company_id` + `site_id` dari konteks token.
- Setiap tulis dalam `TenantService::tx()`; perubahan penting ke `xxt_audit_trail` lewat `audit()`.
- Nomor dokumen hanya lewat `DocSequenceService`.
- Token: 32 byte acak, disimpan `hash('sha256', …)`, `expires_at` 30 hari sliding, `revoked_at`.
- Waktu: lokal tambak `Asia/Jakarta` tanpa offset, format `Y-m-d H:i:s`.
- `offline-sync` ≤ 50 item; urutan resmi: `stocking → transfer → weight_sample → mortality → harvest → stock_transfer → feeding → water_log → water_report → evidence_meta → task_line → task_complete`.
- Validasi lokal = server: bobot 1–5000 g; suhu 0–45, salinitas 0–60, DO 0–20, pH 0–14.
- Tidak ada dependency Composer baru. Tidak menyentuh `docker-compose.prod.yml` (lihat Task 12).
- Migrasi baru saja; migrasi `000001`–`000004` tidak diubah.
- Teks pesan ke pengguna Bahasa Indonesia; kode, nama, commit Inggris (Conventional Commits).
- Tes: `docker compose exec -u www-data app vendor/bin/phpunit --no-coverage` (DB `crab_erp_test`), pola `DatabaseTestTrait` + transaksi per tes seperti `tests/feature/WriteActionsTest.php`.

## Fokus review

1. **Kiriman ulang bersamaan** (HP mengulang saat request pertama masih jalan): pelanggaran UNIQUE `client_reference_id` harus berujung `DUPLICATE`, bukan 500 → tes di Task 4.
2. **Galat tak terduga di tengah kiriman 50 item:** item sebelumnya tetap tersimpan, item rusak di-rollback, sisanya `RETRY_LATER` agar HP mengulang; galat dicatat di log → tes di Task 4.
3. **`captured_at` rusak atau di masa depan** (> 10 menit dari jam server): `FAILED: VALIDATION`, bukan crash → tes di Task 4.
4. **Foto palsu**: sha256 tidak cocok, bukan JPEG walau berekstensi `.jpg`, atau melebihi 2 MB → 422 dan tidak ada berkas tersimpan → tes di Task 9.
5. **Akun dinonaktifkan saat HP masih online:** request berikutnya 401 `TOKEN_INVALID`, dan entri dengan `captured_at` sebelum waktu nonaktif yang dikirim **sebelum** penonaktifan tetap tersimpan → tes di Task 2.

---

## Peta berkas

| Berkas | Tanggung jawab |
|---|---|
| `app/Database/Migrations/2026-12-17-000005_CreateMobileTables.php` | semua tabel spec §5.4 + `crab_batch_headers_all.seed_unit_cost` |
| `app/Services/ApiToken.php` | terbit/cari/cabut token perangkat |
| `app/Libraries/ApiContext.php` | pemegang konteks user API per request |
| `app/Filters/ApiAuthFilter.php` | Bearer → konteks; cek versi build (426) |
| `app/Controllers/Api/ApiController.php` | dasar controller API: `user()`, `ok()`, `fail()`, `run()` |
| `app/Controllers/Api/CrabAuth.php` | login, logout, app-version |
| `app/Controllers/Api/CrabMobile.php` | legal-context, bootstrap, changes, apartment, device, tasks, history, endpoint transaksi tunggal |
| `app/Controllers/Api/CrabSync.php` | offline-sync |
| `app/Controllers/Api/CrabEvidence.php` | evidence meta & upload |
| `app/Services/Crab/MobileData.php` | isi bootstrap/changes/tasks/history |
| `app/Services/Crab/Sync/SyncService.php` | idempotensi, urutan, log, pemetaan hasil |
| `app/Services/Crab/Sync/SyncItem.php` | nilai satu item kiriman |
| `app/Services/Crab/Sync/RetryLater.php` | exception rujukan belum ada |
| `app/Services/Crab/Sync/Handlers/*.php` | satu handler per jenis (12 berkas) |
| `app/Services/Crab/FieldEntryService.php` | diubah: parameter offline + batch dari alokasi box |
| `app/Services/Crab/FeedingService.php`, `HarvestService.php`, `TaskService.php`, `EvidenceService.php`, `NotificationService.php`, `ConflictService.php` | logika baru per domain |
| `app/Commands/Crab*.php` | `crab:generate-tasks`, `mark-missed`, `ready-harvest`, `task-reminder`, `alert-refresh`, `evidence-gdrive` |
| `app/Services/Push/PushDriver.php`, `LogPushDriver.php`; `app/Services/Archive/ArchiveDriver.php`, `LogArchiveDriver.php` | driver uji FCM & GDrive |
| `tests/_support/ApiTestTrait.php` | helper `api()` untuk tes |
| `tests/feature/Api/*Test.php` | tes per kelompok endpoint |
| `docs/api/mobile-api.md` | kontrak untuk aplikasi Flutter |

---

### Task 1 (Fase 10): Migrasi tabel mobile + seeder

**Berkas:**
- Buat: `app/Database/Migrations/2026-12-17-000005_CreateMobileTables.php`
- Ubah: `app/Database/Seeds/FoundationSeeder.php`, `app/Database/Seeds/DevSeeder.php`
- Tes: `tests/database/MobileSchemaTest.php`

**Antarmuka:**
- Menghasilkan tabel: `fnd_user_tokens`, `fnd_mobile_app_versions`, `fnd_mobile_app_version_check_logs`, `crab_device_registrations`,
  `crab_sync_logs`, `crab_task_headers`, `crab_task_lines`, `crab_evidences`, `crab_stock_transfer_headers`, `crab_stock_transfer_lines`,
  `crab_feeding_headers`, `crab_feeding_lines`, `crab_water_reports`, `crab_harvest_headers`, `crab_harvest_lines`, `crab_notifications`;
  kolom `crab_batch_headers_all.seed_unit_cost numeric(18,2)` nullable; FK `crab_cost_details.receipt_evidence_id → crab_evidences`.
- Kolom/constraint persis ERD §4, §5.3–§5.5, §5.7; index ERD §6 yang menyangkut tabel ini. Pakai `$audit`, `$tenant`, `$site`, `$offline`
  dengan gaya migrasi `000004` (SQL Postgres langsung, CHECK huruf besar).
- Tambahan dari spec: `crab_sync_logs` + `company_id`, `site_id`, `device_time timestamp`; `crab_task_lines` UNIQUE NULLS NOT DISTINCT `(task_header_id, rack_id, step_key)`.
- Seeder: `fnd_mobile_app_versions` satu baris (`platform 'ANDROID'`, `min_build_number 1`, `latest_build_number 1`) di `FoundationSeeder`;
  `DevSeeder` mengisi `seed_unit_cost` batch aktif (mis. 3500) dan tidak membuat tugas (tugas dibuat Task 8).

- [ ] **Langkah 1: Tulis tes gagal** `MobileSchemaTest`:
  `testTokenHashUnique` (insert dua token hash sama → exception), `testSyncLogClientRefUnique`, `testFeedingLineOnePerRackPerDay`,
  `testTaskLineUniqueWithNullRack` (dua baris `rack_id` null + `step_key` sama → exception), `testHarvestLineOnePerCycle`,
  `testDownRemovesTables` (rollback ke batch `000004` lalu `crab_sync_logs` tidak ada, lalu migrate lagi).
- [ ] **Langkah 2:** jalankan `docker compose exec -u www-data app vendor/bin/phpunit --no-coverage tests/database/MobileSchemaTest.php` → GAGAL (tabel belum ada).
- [ ] **Langkah 3:** tulis migrasi `CreateMobileTables::up()/down()` dan perubahan seeder.
- [ ] **Langkah 4:** jalankan tes itu + seluruh suite → LULUS; `php spark migrate --all` di DB dev kosong berhasil.
- [ ] **Langkah 5:** commit `feat(db): mobile sync, task, evidence, feeding and harvest tables`.

**Realisasi (17-12-2026):** migrasi `000005` (tabel mobile; memuat `000002` untuk konstanta audit agar upgrade DB lama jalan) + `seed_unit_cost` batch dan baris versi aplikasi di seeder. `down()` diuji manual di dev (bukan PHPUnit, karena rollback dalam kelas `migrateOnce` merusak tes lain); rollback manual itu menghapus seluruh data dev, lalu di-seed ulang.

### Task 2 (Fase 11): Token, filter API, login/logout, versi, device, legal-context

**Berkas:**
- Buat: `app/Services/ApiToken.php`, `app/Libraries/ApiContext.php`, `app/Filters/ApiAuthFilter.php`, `app/Controllers/Api/ApiController.php`, `app/Controllers/Api/CrabAuth.php`, `app/Controllers/Api/CrabMobile.php` (method `legalContext`, `device`), `tests/_support/ApiTestTrait.php`
- Ubah: `app/Config/Routes.php` (grup `api/mobile/crab`, tanpa filter `auth`/`menu`/`csrf`), `app/Config/Filters.php` (alias `api`; `csrf` dikecualikan untuk `api/*`), `app/Services/Crab/AccountService.php` (nonaktifkan akun → `ApiToken::revokeAll`)
- Tes: `tests/feature/Api/AuthTest.php`

**Antarmuka:**
- `ApiToken::issue(string $userId, string $deviceId): string` (token polos, sekali tampil) · `resolve(string $token): ?array{token_id:int,user_id:string,device_id:string}` (perpanjang `expires_at`, set `last_used_at`) · `revoke(int $tokenId): void` · `revokeAll(string $userId): void`.
- `ApiContext::set(array $user): void`, `ApiContext::user(): array` — bentuk `UserAuth::sessionUser()` + `device_id`, `token_id`.
- `ApiAuthFilter`: tanpa/invalid token → 401 `TOKEN_INVALID`; `sessionUser()` null → cabut token itu, 401 `TOKEN_INVALID`; header `X-App-Build` < `min_build_number` → 426 `APP_UPDATE_REQUIRED` (berlaku juga sebelum login, kecuali `app-version/check`).
- `ApiController::run(callable $fn, string $message)` sama perilakunya dengan `CrabController::run`. `ApiController::can(string $menu, string $flag): void` → 403 `FORBIDDEN` dari `MenuAccess::rights()`.
- `POST login {email, password, device_id}` → `{token, expires_at, user:{user_id,name,role,farm}}`; pakai `UserAuth::attempt()` (lockout & pesan generik sudah ada). Peran tanpa hak baca `m.tugas` → 403 `NO_MOBILE_ACCESS`.
- `POST logout` → cabut token request ini. `GET|POST app-version/check` → `{min_build, latest_build, update_required}` + baris log.
- `POST device {platform, app_version, build_number, fcm_token}` → upsert `crab_device_registrations` per `device_id`.
- `GET legal-context` → `{company_id, site_id, site_name, timezone, warehouse_id}`.
- `ApiTestTrait::api(string $method, string $path, array $body = [], string $user = 'RUDI', array $headers = []): array{0:int,1:array}` — terbitkan token lewat `ApiToken::issue`, kirim `Authorization`, `X-Device-Id: TEST-DEVICE`, `X-App-Build: 1`, `X-Device-Time: now`.

- [ ] **Langkah 1: Tulis tes gagal** `AuthTest`: `testLoginReturnsTokenStoredAsHash` (token tidak ada polos di DB; `token_hash = sha256(token)`), `testWrongPasswordGeneric` (401 `INVALID_CREDENTIALS`), `testNoTokenIs401`, `testRevokedTokenIs401`, `testExpiredTokenIs401`, `testDisabledUserTokenRevoked` (nonaktifkan RUDI lewat `AccountService` → request berikutnya 401 dan `revoked_at` terisi), `testOldBuildIs426` (`X-App-Build: 0` → 426 `APP_UPDATE_REQUIRED`), `testLogoutRevokesOnlyThisDevice` (dua perangkat, logout satu, yang lain tetap 200), `testDeviceUpsert`, `testLegalContextOtherSiteNotLeaked` (user TAMBAK2 hanya melihat tambaknya).
- [ ] **Langkah 2:** jalankan `…phpunit --no-coverage tests/feature/Api/AuthTest.php` → GAGAL.
- [ ] **Langkah 3:** implementasi sesuai antarmuka.
- [ ] **Langkah 4:** tes itu + suite penuh → LULUS (tes web tetap lulus: CSRF masih aktif untuk web).
- [ ] **Langkah 5:** commit `feat(api): device tokens, api auth filter, login and app version check`.

**Realisasi (17-12-2026):** `ApiToken` (hash, 30 hari, terikat perangkat, perpanjang saat dipakai), `ApiAuthFilter` (`api`, `api:public`, `api:noversion`). CSRF global kini berkunci dengan pengecualian `api/mobile/crab/*`. `X-App-Build` kosong = build 0. Kode login: `INVALID_CREDENTIALS` 401, `ACCOUNT_LOCKED` 429, `ACCOUNT_DISABLED`/`NO_ACCESS`/`NO_MOBILE_ACCESS` 403.

### Task 3 (Fase 12): Bootstrap, changes, apartment

**Berkas:**
- Buat: `app/Services/Crab/MobileData.php`
- Ubah: `app/Controllers/Api/CrabMobile.php`, `app/Config/Routes.php`
- Tes: `tests/feature/Api/BootstrapTest.php`

**Antarmuka:**
- `MobileData::__construct(array $user, ?BaseConnection $db = null)` (extends `TenantService`).
- `MobileData::snapshot(?string $since = null): array` dengan kunci tetap: `racks`, `apartments`, `batches`, `batch_apartments`, `cycles`, `task_templates`, `tasks` (hari ini s.d. +3, dengan `lines`), `stock_virtual`, `items`, `water_thresholds`, `my_racks`, `sync_cursor`. `$since` → hanya baris `last_update_date >= $since - 1 detik`; baris nonaktif ikut (dengan `enabled_flag`).
- `sync_cursor` = `now()` server (`Y-m-d H:i:s`) diambil **sebelum** query dibaca.
- `MobileData::apartment(string $code): array` — box + rak + siklus aktif + 5 bobot terakhir; tidak ada → 404 `APARTMENT_NOT_FOUND`.
- Rute: `GET bootstrap`, `GET changes?since=` (wajib, format salah → 422 `VALIDATION`), `GET apartment/(:segment)`.

- [ ] **Langkah 1: Tulis tes gagal** `BootstrapTest`: `testBootstrapKeysAndCounts` (360 box, 5 rak, `my_racks == ['A']` untuk RUDI), `testChangesReturnsOnlyUpdated` (ubah catatan rak A → `changes` berisi rak A saja), `testChangesIncludesDisabledRows`, `testApartmentDetail`, `testApartmentOtherSite404` (OWNER2 → 404), `testBootstrapUnder2s` (assert durasi < 2.0 detik untuk data seed).
- [ ] **Langkah 2:** jalankan → GAGAL.
- [ ] **Langkah 3:** implementasi.
- [ ] **Langkah 4:** jalankan → LULUS.
- [ ] **Langkah 5:** commit `feat(api): bootstrap snapshot, delta changes and apartment lookup`.

**Realisasi (17-12-2026):** `MobileData::snapshot()` satu fungsi untuk bootstrap dan delta; cursor = jam DB dengan tumpang tindih 1 detik (`shortcut:` di kode). Delta ikut membawa siklus selesai dan semua status batch supaya HP bisa membersihkan cache.

### Task 4 (Fase 13): Mesin sinkron + tebar

**Berkas:**
- Buat: `app/Services/Crab/Sync/SyncService.php`, `SyncItem.php`, `RetryLater.php`, `Handlers/Handler.php`, `Handlers/StockingHandler.php`, `app/Controllers/Api/CrabSync.php`
- Ubah: `app/Services/Crab/FieldEntryService.php`, `app/Controllers/Catatan/InputManual.php` (pemanggil `stock()`), `app/Controllers/Api/CrabMobile.php` (method `transaction(string $kind)`), `app/Config/Routes.php`
- Tes: `tests/feature/Api/SyncTest.php`, `tests/feature/Api/StockingTest.php`; `tests/feature/WriteActionsTest.php` tetap lulus

**Antarmuka:**
- `final readonly class SyncItem { string $clientRef; string $kind; int $schemaVersion; string $capturedAt; array $payload; string $syncFlag; }`.
- `interface Handler { public function handle(SyncItem $item): int; }` — mengembalikan `target_id`; melempar `RuleException` atau `RetryLater`. Konstruktor handler: `(array $user, BaseConnection $db)`.
- `SyncService::__construct(array $user, ?BaseConnection $db = null)`.
- `SyncService::ORDER` = daftar jenis sesuai batasan global; `SyncService::HANDLERS` = `kind => class` (Task 4 hanya `stocking`; jenis tak dikenal → `FAILED: UNKNOWN_ENDPOINT`). `kind` = segmen terakhir `endpoint`, `-` diganti `_`.
- `SyncService::CONFLICT_CODES = ['APARTMENT_OCCUPIED', 'FEEDING_DUPLICATE', 'STOCK_INSUFFICIENT', 'BATCH_CLOSED']`.
- `SyncService::process(array $transactions, ?string $deviceTime): array{results: list<array{client_reference_id:string, sync_status:string, target_id:?int, error_code:?string, message:?string}>, sync_cursor:string}`.
- Algoritma per item (urut `ORDER`, lalu `captured_at`, lalu posisi asli):
  1. Validasi bentuk (`client_reference_id` 1–64, `captured_at` valid dan ≤ jam server + 10 menit, `schema_version` ∈ {1}) → gagal = `FAILED: VALIDATION`.
  2. Log ada → `DUPLICATE` + `target_id` lama (anak `RETRY_LATER` lama tidak tercatat, lihat 5).
  3. `|deviceTime − now| > 600 dtk` → `syncFlag = 'LATE'`; simpan `clock_skew_sec` ke `crab_device_registrations`.
  4. Savepoint/transaksi item → `handle()`. `RuleException` dengan kode ∈ `CONFLICT_CODES` → `CONFLICT` (payload disimpan, tanpa posting). `RuleException` lain → `FAILED`. `RetryLater` → `RETRY_LATER`. Pelanggaran UNIQUE `client_reference_id` → `DUPLICATE`. `Throwable` lain → rollback item, `log_message('error')`, item ini dan sisanya `RETRY_LATER`, hentikan loop.
  5. Tulis `crab_sync_logs` untuk semua status kecuali `RETRY_LATER`.
- `FieldEntryService::stock(string $code, float $weightG, ?float $cost, string $capturedAt, array $offline = []): array{apt:string, cycle_id:int, stocking_id:int}` — `$offline` = `client_reference_id`, `device_id`, `sync_flag`, `seed_grade`, `seed_source`, `batch_header_id`. Batch dari alokasi box (batch `ACTIVE`/`HARVESTING` yang memuat box); `batch_header_id` dikirim & beda → `NOT_IN_BATCH` (422). `$cost` null → `seed_unit_cost` batch, null juga → 0. `crab_cycles.client_reference_id` = milik tebar. `activeBatch()` tidak lagi dipakai `stock()`.
- Endpoint tunggal `POST stocking` (dan nanti semua jenis): `CrabMobile::transaction($kind)` membungkus body jadi satu item → `POSTED`/`DUPLICATE` 200 `{sync_status, target_id}`; `CONFLICT` 409 dengan kode konflik + `data.sync_status = 'CONFLICT'`; `RETRY_LATER` 409 `RETRY_LATER`; `FAILED` = status dari `RuleException`. Hak per jenis: `stocking`→`m.tebar` insert.
- `POST offline-sync {device_id, app_build, transactions[]}` → > 50 item 422 `BATCH_TOO_LARGE`; selalu 200 dengan `results` per item.

- [ ] **Langkah 1: Tulis tes gagal** `SyncTest`: `testResendIsDuplicateWithSameTarget`, `testConcurrentDuplicateViaUniqueViolation` (sisipkan log dulu langsung di DB lalu kirim → `DUPLICATE`, tanpa 500), `testOrderAppliedRegardlessOfInputOrder` (kirim weight_sample sebelum stocking dengan `cycle_client_ref` ke tebar itu — setelah Task 5 ada; di Task 4 uji dengan handler tiruan terdaftar lewat `HANDLERS` di tes), `testUnexpectedErrorStopsAndRetriesRest` (handler tiruan melempar `RuntimeException` di item ke-2 dari 3 → item 1 `POSTED` tersimpan, item 2–3 `RETRY_LATER`, tidak ada log untuk 2–3), `testFutureCapturedAtFails` (+11 menit → `FAILED VALIDATION`), `testClockSkewMarksLate` (`X-Device-Time` −15 menit → baris `sync_flag = 'LATE'`), `testOver50Rejected`, `testUnknownEndpointFailed`.
  `StockingTest`: `testStockingPosts` (siklus `GROWING`, `expected_harvest_date = tanggal + duration_days`, `seed_unit_cost = 3500`), `testOccupiedIsConflictAndLogged` (409 `APARTMENT_OCCUPIED`, log `CONFLICT` dengan payload, tidak ada siklus baru), `testQuarantineBoxFailed` (422 `QUARANTINE_BOX`), `testWrongBatchFailed` (`NOT_IN_BATCH`), `testWeightOutOfRange` (0 dan 5000 → 422 `VALIDATION`), `testOtherSiteCannotStock` (OWNER2 → 404 `APARTMENT_NOT_FOUND`), `testWorkerWithoutRight403` (cabut `m.tebar` insert → 403).
- [ ] **Langkah 2:** jalankan kedua berkas → GAGAL.
- [ ] **Langkah 3:** implementasi; sesuaikan pemanggil web `InputManual` (`$cost` dari form tetap dipakai).
- [ ] **Langkah 4:** kedua berkas + suite penuh → LULUS.
- [ ] **Langkah 5:** commit `feat(api): offline-sync engine with idempotency, ordering and conflict log; stocking`.

**Realisasi (17-12-2026):** `SyncService` + `SyncItem` + `BaseHandler`/`Handler` + `CrabSync`/`CrabMobile::transaction`. Rollback per item lewat SAVEPOINT (galat DB di CI4 membuka semua level transaksi); galat DB saat kiriman kembar → baca ulang log → `DUPLICATE`; galat tak terduga → item ini dan sisanya `RETRY_LATER`. Sebelum handler: baris dengan `client_reference_id` sama di tabel target → `DUPLICATE`. Kiriman ulang mengembalikan hasil tersimpan (`REJECTED` → FAILED). Tebar dari HP memakai batch alokasi box (`NOT_IN_BATCH` 422).

### Task 5 (Fase 14): Karantina, bobot, mortalitas, panen

**Berkas:**
- Buat: `Handlers/TransferHandler.php`, `WeightSampleHandler.php`, `MortalityHandler.php`, `HarvestHandler.php`, `app/Services/Crab/HarvestService.php`
- Ubah: `FieldEntryService.php` (`weigh`, `death` diberi `$capturedAt` + `$offline` seperti `stock`), `BatchService::moveQuarantine` (dipakai handler transfer dengan box tujuan), `SyncService::HANDLERS`, `Routes.php`
- Tes: `tests/feature/Api/CycleEntriesTest.php`

**Antarmuka:**
- Rujukan siklus: payload membawa `apartment_code` **atau** `cycle_client_ref`. `cycle_client_ref` tidak ditemukan → `RetryLater`; ditemukan sebagai log `CONFLICT` terbuka → `RetryLater`; log `REJECTED` → `RuleException('PARENT_REJECTED', …, 422)`. Helper bersama: `Handler` dasar `resolveCycle(array $payload): array` di `Handlers/CycleHandler.php` (abstract).
- `transfer {cycle_client_ref|apartment_code, to_apartment_code, reason}`: tujuan harus box karantina kosong di batch sama (`QUARANTINE_ONLY`, `APARTMENT_OCCUPIED`); asal kembali kosong; riwayat siklus utuh (F-21). Hak `m.karantina`.
- `weight_sample {…, weight_g}`: satu per siklus per hari (`WEIGHT_DUPLICATE` → `FAILED` 409, bukan konflik). Hak `m.tebar`.
- `mortality {…, cause, disposal_method?, estimated_weight_g?}`: siklus `DEAD`, box kosong. Hak `m.mortalitas`.
- `HarvestService::addLine(array $cycle, float $weightG, string $grade, string $capturedAt, array $offline): int` — header `DRAFT` per batch per tanggal (buat bila belum ada, nomor `PNN`), siklus `HARVESTED`, box kosong, `grade ∈ {FI, BS, STI}`. Header `POSTED` untuk tanggal itu sudah ada → header `DRAFT` baru. Hak `m.panen`.
- Batch ditutup (spec §5.8): handler non-stok dengan `captured_at::date <= close_date` → `sync_flag='LATE'`; `transfer`/`harvest` → `RuleException('BATCH_CLOSED')` (jadi `CONFLICT`); `captured_at::date > close_date` → `RuleException('BATCH_CLOSED', …, 422)` (jadi `FAILED`). Dua kasus `BATCH_CLOSED` dibedakan lewat status: 409 = konflik, 422 = gagal — `SyncService` memetakan `CONFLICT` hanya bila status 409.

- [ ] **Langkah 1: Tulis tes gagal** `CycleEntriesTest`: `testWeightByCycleClientRefInSameBatch` (stocking + weight dalam satu kiriman, urutan terbalik → keduanya `POSTED`), `testWeightRefMissingRetryLater`, `testChildOfConflictRetriesThenFailsAfterReject` (tebar `CONFLICT` → bobot `RETRY_LATER`; tolak tebar lewat `ConflictService` Task 11 — di task ini set `resolution='REJECTED'` langsung di DB → kirim ulang bobot `FAILED PARENT_REJECTED`), `testTransferToQuarantine` (asal kosong, tujuan terisi, `crab_apartment_transfers` ada), `testTransferToProductionBoxFailed`, `testMortalityEmptiesBox`, `testHarvestCreatesDraftHeaderAndClosesCycle`, `testHarvestTwiceSameCycleFailed`, `testClosedBatchLateVsConflictVsFailed` (tiga kasus spec §5.8), `testOtherSiteRejected` untuk keempat jenis.
- [ ] **Langkah 2:** jalankan → GAGAL.
- [ ] **Langkah 3:** implementasi; tes web `WriteActionsTest` tetap lulus.
- [ ] **Langkah 4:** jalankan + suite → LULUS.
- [ ] **Langkah 5:** commit `feat(api): quarantine transfer, weight sample, mortality and harvest draft lines`.

**Realisasi (17-12-2026):** `CycleHandler` (rujukan `cycle_client_ref` atau `apartment_code`), `TransferHandler` (eksplisit, produksi ↔ karantina), `WeightSampleHandler`, `MortalityHandler`, `HarvestHandler` + `HarvestService::addLine` (satu header DRAFT per batch per tanggal, nomor PNN). Batch tutup: entri ≤ tanggal tutup yang menggerakkan populasi/stok → CONFLICT `BATCH_CLOSED`, lainnya `LATE`; setelah tutup → FAILED. Pekerja mendapat hak `m.karantina` RI.

### Task 6 (Fase 15): Ambil pakan & pemberian pakan

**Berkas:**
- Buat: `Handlers/StockTransferHandler.php`, `Handlers/FeedingHandler.php`, `app/Services/Crab/FeedingService.php`
- Ubah: `SyncService::HANDLERS`, `Routes.php`
- Tes: `tests/feature/Api/FeedTest.php`

**Antarmuka:**
- `FeedingService::takeFeed(int $batchId, array $lines, string $capturedAt, array $offline): int` — `lines: list<{item_id, qty}>`; header+line `crab_stock_transfer_*`, `StockService::transfer()` gudang tambak → `virtual_warehouse_id`, simpan `source_available_qty`, `unit_cost`. Stok kurang → `STOCK_INSUFFICIENT` (409 = konflik). Hak `m.pakan` insert.
- `FeedingService::feed(int $batchId, string $rackCode, int $itemId, float $qtyKg, string $capturedAt, array $offline): int` — header per batch per tanggal (`captured_at::date`), line per rak; `occupied_count` = box terisi rak itu saat itu; `StockService::post()` `CRAB_FEED_USAGE` dari gudang virtual (qty negatif), `unit_cost` = rata-rata gudang virtual. Rak+tanggal sudah ada → `FEEDING_DUPLICATE` (409). Stok virtual kurang → `STOCK_INSUFFICIENT`.
- Batch ditutup: keduanya mengikuti aturan stok di Task 5 (`BATCH_CLOSED` 409/422).

- [ ] **Langkah 1: Tulis tes gagal** `FeedTest`: `testTakeFeedMovesStock` (saldo gudang tambak turun, virtual naik, ledger 2 baris), `testTakeFeedInsufficientConflict` (tanpa mutasi stok, log `CONFLICT`), `testFeedPostsUsageAtAverageCost`, `testFeedWithoutVirtualStockConflict`, `testSecondFeedSameRackDayConflict` (`FEEDING_DUPLICATE`, baris tetap satu), `testFeedOtherSiteRack404`, `testFeedQtyMustBePositive` (0 → 422).
- [ ] **Langkah 2:** → GAGAL. **Langkah 3:** implementasi. **Langkah 4:** → LULUS.
- [ ] **Langkah 5:** commit `feat(api): feed pickup to batch virtual warehouse and daily feeding per rack`.

**Realisasi (17-12-2026):** `FeedingService::takeFeed` (TRF) dan `feed` (FED, header `ON CONFLICT DO NOTHING`, pakan ganda → `FEEDING_DUPLICATE`). **Bug Task 4 ditemukan & diperbaiki:** level transaksi `StockService` yang tertinggal setelah item gagal membuat item sesudahnya tidak ter-commit; `undo()` kini membuka sampai level item, dengan asersi regresi.

### Task 7 (Fase 16): Cek air, laporan air, notifikasi

**Berkas:**
- Buat: `Handlers/WaterLogHandler.php`, `Handlers/WaterReportHandler.php`, `app/Services/Crab/NotificationService.php`
- Ubah: `FieldEntryService::water` (parameter `$capturedAt` + `$offline`, iso_week dari `captured_at`), `SyncService::HANDLERS`, `Routes.php`
- Tes: `tests/feature/Api/WaterTest.php`

**Antarmuka:**
- `water_log {rack_code, temperature_c, salinity_ppt, dissolved_oxygen, ph?}` — satu per rak per minggu ISO (`WATER_DUPLICATE` 409 → `FAILED`, bukan konflik); di luar ambang tambak → `is_out_of_range`, `action_advice` (aturan saran yang sudah ada di `FieldEntryService::water`), dan `NotificationService::notifyRoles(['CRAB_OWNER','CRAB_MANAGER'], 'WATER_ALERT', $title, $message, 'WATER_LOG', $id)`. Hak `m.air`.
- `water_report {rack_code, issue, note?}` → `crab_water_reports` `OPEN` + notifikasi `WATER_ALERT`. Hak `m.air`.
- `SyncService` memanggil `notifyRoles(['CRAB_OWNER','CRAB_MANAGER'], 'SYNC_CONFLICT', …, 'SYNC_LOG', $syncLogId)` setiap item berstatus `CONFLICT` (PRD §10.5); tambah tes `testConflictNotifiesOwner` di `WaterTest`.
- `NotificationService::notifyRoles(array $resp, string $type, string $title, string $message, ?string $refType, ?int $refId): int` (jumlah baris); `push_status = 'PENDING'`.

- [ ] **Langkah 1: Tulis tes gagal** `WaterTest`: `testNormalWaterNoNotification`, `testOutOfRangeNotifiesOwnerAndManager` (2 baris notifikasi, bukan untuk pekerja), `testSecondCheckSameWeekFailed`, `testPhysicalRangeValidation` (suhu 46 → 422), `testWaterReportOpen`, `testOtherSiteRack404`.
- [ ] **Langkah 2:** → GAGAL. **Langkah 3:** implementasi. **Langkah 4:** → LULUS.
- [ ] **Langkah 5:** commit `feat(api): weekly water check, water problem report and owner alerts`.

**Realisasi (17-12-2026):** Kode tetap `WATER_CHECK_EXISTS` (409, FAILED) seperti web, bukan `WATER_DUPLICATE`. `batch_header_id` dan pH opsional. `NotificationService::notifyRoles/notifyManagers`; `SYNC_CONFLICT` dibuat dalam transaksi yang sama dengan log bentrok.

### Task 8 (Fase 17): Tugas — penjadwal, F-15, endpoint tugas

**Berkas:**
- Buat: `app/Services/Crab/TaskService.php`, `app/Commands/CrabGenerateTasks.php`, `CrabMarkMissed.php`, `CrabReadyHarvest.php`, `app/Commands/Concerns/AdvisoryLock.php`, `Handlers/TaskLineHandler.php`, `Handlers/TaskCompleteHandler.php`
- Ubah: `BatchService` (+ `schedule(string $batchNum, int $days, ?string $feedTime, ?int $waterWeekday): array`), `app/Controllers/Budidaya/Batch.php` + rute `PATCH crab/ajax/budidaya/jadwal`, view/JS form batch (isian durasi, jam pakan, hari cek air, harga bibit per ekor; batch aktif tanpa harga bibit diberi label "Harga bibit belum diisi"), `MobileData` (tugas), `CrabMobile::tasks`, `SyncService::HANDLERS`, `docker-compose.yml` (service `scheduler` dev)
- Tes: `tests/feature/Api/TaskTest.php`, `tests/feature/SchedulerTest.php`, tambahan di `WriteActionsTest`

**Antarmuka:**
- `TaskService::generate(string $date): int` — untuk tiap batch `ACTIVE`/`HARVESTING` tambak, tiap template aktif: `DAILY` tiap hari, `WEEKLY` hanya bila `ISODOW(date) = water_check_weekday` (template `WATER_CHECK`) — `ON CONFLICT DO NOTHING` pada `UNIQUE(batch, template, due_date)`. `FEEDING` memakai `feed_time` batch bila ada. Line: `PER_RACK` = semua rak batch (termasuk karantina), `CHECKLIST` = `checklist_items`. Mengembalikan jumlah header baru.
- Perintah `crab:generate-tasks [--date=Y-m-d] [--days=4]` (hari ini s.d. +3, semua tambak), `crab:mark-missed [--date]` (`PENDING`/`IN_PROGRESS` dengan `due_date < date` atau `= date` setelah 23:55 → `MISSED`), `crab:ready-harvest [--date]` (`GROWING` dengan `expected_harvest_date <= date` → `READY_HARVEST`). Semua memakai `AdvisoryLock::withLock(string $name, callable $fn): bool` (`pg_try_advisory_lock`); terkunci → keluar 0 dengan pesan.
- `BatchService::create()` menerima `?float $seedUnitCost`; `schedule()` juga menerima `?float $seedUnitCost` (bisa diubah selama batch belum `CLOSED`).
- `BatchService::schedule()`: durasi 25–35 hari (PRD §8, owner bisa mengubah); siklus `GROWING` yang ada **tidak** diubah; tugas masa depan yang belum dikerjakan untuk tanggal ≥ besok dihapus lalu digenerate ulang. Hak `budidaya` edit.
- `task_line {task_header_id|task_client_ref?, rack_code?, step_key?}` → `done_at/done_by`; header jadi `IN_PROGRESS`; sudah dicentang (siapa pun) → `DUPLICATE`-setara: handler mengembalikan `task_line_id` yang ada (bukan error). Hak `m.tugas` edit.
- `task_complete {task_header_id}` → semua line selesai (`SUBTASKS_INCOMPLETE` 422), template `requires_photo` wajib ada `crab_evidences` `source_doc_type='TASK'` untuk tugas itu (`PHOTO_REQUIRED` 422), set `DONE`, `completed_at = captured_at`, `completion_client_ref`, `evidence_pending = (upload_status = 'META_ONLY')`. Tugas `MISSED` boleh diselesaikan (tercatat terlambat, `sync_flag='LATE'`).
- `GET tasks?date=` → tugas tanggal itu + line + `is_mine` (rak di `crab_rack_assignments` user); urut `is_mine` dulu lalu `due_time`.
- Service `scheduler` di `docker-compose.yml` dev: image app yang sama, loop `while true` menjalankan perintah sesuai jadwal LLD §7 (cukup: generate-tasks 00:05, ready-harvest 00:10, mark-missed 23:55, task-reminder & alert-refresh periodik, evidence-gdrive tiap 10 menit).

- [ ] **Langkah 1: Tulis tes gagal** `SchedulerTest`: `testGenerateIdempotent` (dua kali → jumlah header sama), `testWeeklyOnlyOnWaterWeekday`, `testPerRackLinesIncludeQuarantine`, `testMarkMissed`, `testReadyHarvest`, `testLockPreventsParallelRun` (pegang lock di koneksi lain → perintah keluar tanpa membuat tugas).
  `TaskTest`: `testTasksSortedMineFirst`, `testTaskLineIdempotentAcrossWorkers` (RUDI dan SITI mencentang line sama → satu baris, keduanya sukses), `testCompleteNeedsAllLines`, `testCompleteNeedsPhotoWhenRequired` (template FEEDING tanpa evidence → `PHOTO_REQUIRED`; setelah evidence meta Task 9 — di task ini sisipkan baris `crab_evidences` langsung → `DONE`, `evidence_pending = true`), `testCompleteWithoutPhotoTemplate`, `testOtherSiteTask404`.
  `WriteActionsTest`: `testScheduleChangeRegeneratesFutureTasks`, `testScheduleDurationRange` (24 → 422).
- [ ] **Langkah 2:** → GAGAL. **Langkah 3:** implementasi. **Langkah 4:** → LULUS; `docker compose up -d scheduler` lalu `docker compose logs scheduler` menunjukkan perintah berjalan tanpa error.
- [ ] **Langkah 5:** commit `feat(tasks): daily task generation, missed/ready-harvest jobs, per-batch schedule and task endpoints`.

**Realisasi (17-12-2026):** `TaskService` (generate/markMissed/readyHarvest/checkLine/complete), perintah `crab:generate-tasks`, `crab:mark-missed`, `crab:ready-harvest` dengan advisory lock; opsi spark dipisah spasi. `BatchService::schedule` (durasi 15–60 hari seperti form web) menghapus hanya tugas PENDING masa depan yang belum disentuh lalu membuat ulang. Kode rak dipakai persis (rak karantina "Karantina"). Service `scheduler` di compose dev (`docker/scheduler.sh`).

### Task 9 (Fase 18): Foto bukti

**Berkas:**
- Buat: `app/Services/Crab/EvidenceService.php`, `app/Controllers/Api/CrabEvidence.php`, `Handlers/EvidenceMetaHandler.php`, `app/Services/Archive/ArchiveDriver.php`, `LogArchiveDriver.php`, `app/Commands/CrabEvidenceGdrive.php`, `app/Controllers/Catatan/Bukti.php` (method `view`)
- Ubah: `SyncService::HANDLERS`, `Routes.php` (`GET crab/evidence/(:num)/view` di grup web `auth`), `app/Config/Crab.php` atau `.env.example` (`crab.evidenceMaxBytes = 2097152`, `crab.archiveDriver = log`)
- Tes: `tests/feature/Api/EvidenceTest.php`

**Antarmuka:**
- `evidence_meta {source_doc_type, source_doc_id?|source_client_ref?, original_file_name, sha256, size_bytes, mime_type}` → `crab_evidences` `META_ONLY`; `source_doc_type ∈ {TASK, MORTALITY, WATER_REPORT, HARVEST, TRANSFER}`; rujukan offline belum ada → `RetryLater`. Untuk `TASK`, `source_doc_id` = `task_header_id`.
- `POST evidence/upload` (multipart: `client_reference_id`, `file`) → metadata harus ada (`EVIDENCE_META_MISSING` 404), tambak sama; `finfo` mime `image/jpeg` (`EVIDENCE_TYPE` 422), ukuran ≤ `evidenceMaxBytes` (`EVIDENCE_TOO_LARGE` 422), `hash_file('sha256') === sha256` (`EVIDENCE_HASH_MISMATCH` 422); simpan `WRITEPATH . 'uploads/crab_evidence/{company}/{site}/{Y}/{m}/' . bin2hex(random_bytes(16)) . '.jpg'`; `RECEIVED`, `PENDING_GDRIVE`; tugas terkait `evidence_pending=false`. Sudah `RECEIVED` → 200 tanpa menulis ulang. Gagal validasi → berkas sementara dihapus.
- `ArchiveDriver::upload(string $path, string $folder): array{file_id:string, url:string}`; `LogArchiveDriver` mencatat ke log dan mengembalikan id tiruan `log-<sha256 8 char>`.
- `crab:evidence-gdrive [--limit=20] [--max-attempts=5] [--dry-run]` → `PENDING_GDRIVE`/`RETRY` → `UPLOADED` atau `RETRY`/`FAILED` setelah 5 percobaan; `--dry-run` tidak mengubah DB.
- `GET crab/evidence/{id}/view` → cek `company_id/site_id` sesi (404 bila beda), sajikan berkas dengan `Content-Type: image/jpeg`, `Cache-Control: private`; berkas lokal tidak ada & ada `gdrive_url` → redirect.

- [ ] **Langkah 1: Tulis tes gagal** `EvidenceTest`: `testMetaThenUploadReceived` (berkas ada di path, `evidence_pending` tugas false), `testUploadWithoutMeta404`, `testHashMismatchRejectedNoFile`, `testPngRenamedJpgRejected`, `testTooLargeRejected`, `testReuploadIdempotent`, `testOtherSiteCannotUpload`, `testViewOtherSite404`, `testGdriveCommandMarksUploaded` (driver log), `testGdriveDryRunNoChange`.
- [ ] **Langkah 2:** → GAGAL. **Langkah 3:** implementasi. **Langkah 4:** → LULUS.
- [ ] **Langkah 5:** commit `feat(evidence): photo metadata, upload with integrity checks, archive job and private view`.

**Realisasi (17-12-2026):** `app/Config/Crab.php`, `EvidenceService` (meta + upload: ukuran, tipe dari isi berkas, sha256; berkas sementara selalu dihapus), `LogArchiveDriver`, `crab:evidence-gdrive`, `Catatan\Bukti::view` (cek tambak, `nosniff`). Unggahan tidak memakai `is_uploaded_file()` (selalu gagal di tes); diganti cek `UPLOAD_ERR_OK` + berkas sementara ada.

### Task 10 (Fase 19): Riwayat, pengingat, peringatan

**Berkas:**
- Buat: `app/Services/Push/PushDriver.php`, `LogPushDriver.php`, `app/Commands/CrabTaskReminder.php`, `CrabAlertRefresh.php`
- Ubah: `MobileData` (+ `history`), `CrabMobile::history`, `NotificationService` (+ `sendPending(PushDriver $d): int`), `Routes.php`
- Tes: `tests/feature/Api/HistoryTest.php`, `tests/feature/SchedulerTest.php`

**Antarmuka:**
- `GET history?page=&per_page=` (`per_page` ≤ 200, default 50) → entri user ini (dari `crab_sync_logs` user + device) terbaru dulu: `{client_reference_id, kind, captured_at, sync_status, error_code, message, resolution}`; dipakai HP untuk menampilkan status per entri (F-17).
- `PushDriver::send(string $fcmToken, string $title, string $body, array $data): bool`; `LogPushDriver` mencatat ke log, selalu true.
- `crab:task-reminder`: tugas `PENDING` lewat `due_time + 30 menit` hari ini → satu `TASK_REMINDER` per tugas per hari untuk pekerja tambak (cek dobel lewat `ref_doc_id`), lalu `sendPending`.
- `crab:alert-refresh`: stok gudang virtual batch aktif di bawah pemakaian 2 hari (rata-rata 7 hari terakhir) → notifikasi `notif_type 'SYSTEM'` (judul "Stok pakan batch menipis") ke owner & manager; satu per item per hari. (Air di luar ambang sudah dinotifikasi saat posting, Task 7.)

- [ ] **Langkah 1: Tulis tes gagal** `HistoryTest`: `testHistoryOnlyOwnEntries`, `testHistoryPaginationCap` (`per_page=500` → 200), `testHistoryShowsConflictAndResolution`. `SchedulerTest`: `testReminderOncePerTaskPerDay`, `testAlertLowVirtualStockOncePerDay`.
- [ ] **Langkah 2:** → GAGAL. **Langkah 3:** implementasi. **Langkah 4:** → LULUS.
- [ ] **Langkah 5:** commit `feat(api): entry history, task reminders and low-stock alerts (log push driver)`.

**Realisasi (17-12-2026):** `GET history` (milik user, terbaru dulu, maks. 200), `PushDriver`/`LogPushDriver` + `NotificationService::sendPending` (tanpa token FCM → SKIPPED), `crab:task-reminder` (sekali per tugas per pekerja), `crab:alert-refresh` (stok virtual < 2 × rata-rata 7 hari, sekali per item per hari).

### Task 11 (Fase 20): Web Catatan nyata

**Berkas:**
- Buat: `app/Services/Crab/ConflictService.php`
- Ubah: `app/Controllers/Catatan/Tinjau.php`, `app/Services/Crab/PageData.php` (kunci data `catatan`), view & JS halaman Catatan (tab Perlu ditinjau, Foto bukti, Laporan air, Panen draft), `app/Controllers/Shell.php` (badge), `HarvestService` (+ `post`), `Routes.php`
- Tes: `tests/feature/ConflictReviewTest.php`, tambahan `tests/database/PageDataTest.php`

**Antarmuka:**
- `ConflictService::resolve(int $syncLogId, string $action, string $note): array` — `$action ∈ {ACCEPT, MERGE, REJECT}`; alasan wajib untuk `REJECT` (min 5 karakter). `ACCEPT` = jalankan handler yang sama dengan `SyncItem` dari payload log (kode konflik yang sama lagi → 409, log tetap terbuka); `FEEDING_DUPLICATE` + `ACCEPT` = balik line lama (`REVERSAL` stok) lalu posting baru; `MERGE` hanya untuk `FEEDING_DUPLICATE` (jumlahkan ke line lama + posting selisih), lainnya → 422 `MERGE_NOT_ALLOWED`. Hasil tercatat di `resolution`, `resolved_by/at`, `resolution_note`, `target_id`, dan `xxt_audit_trail`. Hak `catatan` edit.
- `HarvestService::post(int $headerId, array $data): array` — `customer_name` wajib, `driver_name`, `vehicle_no`, `unit_price_per_kg` per grade; hitung `line_amount`, `total_qty`, `total_weight_kg`, `total_amount`; `DRAFT → POSTED` dalam satu transaksi; header `POSTED` → 409 `DOCUMENT_POSTED`. Hak `catatan` edit.
- Laporan air: `PATCH crab/ajax/catatan/laporan-air/{id}` `{status: ACKNOWLEDGED|RESOLVED}`.
- Galeri: filter tanggal, pekerja, rak, tugas; gambar lewat `GET crab/evidence/{id}/view`.
- Kunci data `catatan`: `conflicts`, `evidences`, `waterReports`, `harvestDrafts`, `batches`; pita "Data contoh" dihapus; badge = jumlah `CONFLICT` dengan `resolution IS NULL`.

- [ ] **Langkah 1: Tulis tes gagal** `ConflictReviewTest`: `testAcceptOccupiedStillBlockedWhileBoxFull`, `testAcceptAfterBoxEmptied` (mortalitas box itu lalu terima → siklus baru, log `ACCEPTED`), `testFeedingDuplicateAcceptReplaces` (stok virtual akhir = awal − qty baru), `testFeedingDuplicateMerge` (qty line = jumlah keduanya), `testMergeNotAllowedForStocking`, `testRejectNeedsNote`, `testStockInsufficientAcceptAfterPickup`, `testResolvedLogHiddenFromBadge`, `testManagerCanResolveWorkerCannot` (pekerja tanpa hak web → 403), `testOtherSiteCannotResolve`, `testHarvestPostLocksDocument`.
  `PageDataTest`: `testCatatanKeysFromDatabase`.
- [ ] **Langkah 2:** → GAGAL. **Langkah 3:** implementasi (UI mengikuti pola halaman lain: Bootstrap + jQuery, SweetAlert2 untuk konfirmasi + alasan).
- [ ] **Langkah 4:** → LULUS; buka `/catatan` di preview sebagai HENDRA dan NADIA, cek tiap tab tanpa error konsol.
- [ ] **Langkah 5:** commit `feat(web): real Catatan — conflict review, photo gallery, water reports and harvest posting`.

**Realisasi (17-12-2026):** `ConflictService::resolve` (ACCEPT menjalankan ulang handler atas nama pekerja; MERGE hanya pakan ganda dengan item sama), migrasi tambahan `000006` (line pakan POSTED/REVERSED + REVERSAL stok, unik parsial per rak per hari), `HarvestService::post`, status laporan air, kunci data `catatan` dan badge dari DB. UI memakai modal bawaan (`CH.ui.modal`), bukan SweetAlert2. Diperiksa di preview sebagai owner dan manajer tanpa error konsol.

### Task 12 (Fase 21): Kontrak API + verifikasi menyeluruh

**Berkas:**
- Buat: `docs/api/mobile-api.md`
- Ubah: `crabhub-web-cms/README.md` (bagian API mobile & scheduler), `docs/plans/2026-12-17-mobile-api-plan.md` (catatan realisasi per fase, seperti plan backend web)

**Isi kontrak:** header wajib; format respons; daftar endpoint dengan contoh request/respons nyata (diambil dari output tes/curl, bukan dikarang); payload tiap jenis `offline-sync`; tabel `sync_status` dan apa yang harus dilakukan HP untuk tiap status (`POSTED`/`DUPLICATE` → tandai tersinkron; `CONFLICT` → "perlu ditinjau", jangan kirim ulang; `FAILED` → tampilkan pesan; `RETRY_LATER` → ulang dengan backoff 30 dtk → 2 mnt → 10 mnt → 30 mnt + jitter); semua kode error per endpoint; aturan waktu & `sync_cursor`; aturan foto (meta dulu, berkas belakangan, ≤ 2 MB JPEG, sha256).

- [ ] **Langkah 1:** `docker compose exec -u www-data app vendor/bin/phpunit --no-coverage` → semua LULUS (catat jumlah tes).
- [ ] **Langkah 2:** uji manual alur penuh dengan curl di dev: login RUDI → bootstrap → offline-sync (stocking, take feed, feeding, water_log, evidence_meta, task_line, task_complete) → evidence/upload → ulangi kiriman (semua `DUPLICATE`) → login HENDRA di web, lihat Catatan. Simpan respons sebagai contoh di kontrak.
- [ ] **Langkah 3:** tulis `docs/api/mobile-api.md` + README.
- [ ] **Langkah 4:** catat sebagai langkah tertunda yang **menunggu izin owner**: service `scheduler` di `docker-compose.prod.yml`, kredensial FCM & Google Drive (ganti driver log), rate limit nginx untuk `api/mobile/crab/login`.
- [ ] **Langkah 5:** commit `docs(api): mobile API contract and realization notes`.

**Realisasi (17-12-2026):** `docs/api/mobile-api.md` dari respons nyata alur penuh di dev (login RUDI → bootstrap → tasks → offline-sync 11 item: tebar, ambil pakan, pakan, cek air, 5 sub-tugas, meta foto, selesai tugas → unggah foto → kirim ulang semua = DUPLICATE/FAILED tersimpan → changes → history; tanpa token → 401). README: bagian API mobile & penjadwal + kunci config. Suite: 184 tes lulus. **Menunggu izin owner:** service `scheduler` di `docker-compose.prod.yml`, kredensial FCM & Google Drive (ganti driver `log`), rate limit nginx untuk `api/mobile/crab/login`.

