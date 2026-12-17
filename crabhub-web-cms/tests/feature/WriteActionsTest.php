<?php

use App\Database\Seeds\DevSeeder;
use App\Libraries\MenuAccess;
use App\Services\Crab\PageData;
use App\Services\UserAuth;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Fase 8: aksi tulis /crab/ajax/* lewat HTTP — sukses, aturan bisnis yang menolak, hak per metode, dan isolasi tambak.
 *
 * @internal
 */
final class WriteActionsTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $refresh     = true;
    protected $migrateOnce = true;
    protected $seedOnce    = true;
    protected $namespace   = null;
    protected $seed        = DevSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        MenuAccess::forget();
        $this->db->transBegin();
        $filters                    = config('Filters'); // token CSRF diuji di WebAuthTest
        unset($filters->globals['before']['csrf']); // csrf terdaftar dengan pengecualian api/mobile/crab/*
    }

    protected function tearDown(): void
    {
        if ($this->db->transDepth > 0) {
            $this->db->transRollback();
        }
        $this->db->resetTransStatus();
        parent::tearDown();
    }

    /** Kirim aksi sebagai pengguna; mengembalikan [status HTTP, body JSON]. */
    private function act(string $method, string $path, array $body = [], string $user = 'HENDRA'): array
    {
        $result = $this->withSession(['user' => ['user_id' => $user]])->withBodyFormat('json')->call($method, '/crab/ajax/' . $path, $body);

        return [$result->response()->getStatusCode(), json_decode($result->getJSON() ?: '[]', true)];
    }

    private function scalar(string $sql, array $binds = []): mixed
    {
        return array_values($this->db->query($sql, $binds)->getRowArray() ?? [null])[0];
    }

    /** Box produksi kosong & box berisi di batch berjalan seed. */
    private function box(bool $filled): string
    {
        return $this->scalar(
            "SELECT a.apartment_code FROM crab_apartments a JOIN crab_racks r USING (rack_id) WHERE NOT r.is_quarantine AND a.enabled_flag
               AND EXISTS (SELECT 1 FROM crab_batch_apartments ba WHERE ba.apartment_id = a.apartment_id)
               AND " . ($filled ? '' : 'NOT ') . "EXISTS (SELECT 1 FROM crab_cycles c WHERE c.apartment_id = a.apartment_id AND c.cycle_status = 'GROWING')
             ORDER BY a.apartment_code LIMIT 1",
        );
    }

    public function testStockingFillsEmptyBoxOnceAndIsMarkedWeb(): void
    {
        $code = $this->box(false);
        $body = ['apt' => $code, 'weightG' => '68.5', 'costIdr' => '4500', 'date' => date('Y-m-d')];

        [$status, $json] = $this->act('post', 'input-manual/tebar', $body);
        $this->assertSame(200, $status);
        $this->assertSame(['200', 'success', "Tebar {$code} disimpan"], [$json['error_code'], $json['status'], $json['message']]);
        $this->assertSame('OCCUPIED', $this->scalar('SELECT apartment_status FROM crab_apartments WHERE apartment_code = ?', [$code]));
        $this->assertNull($this->scalar('SELECT s.device_id FROM crab_stockings s JOIN crab_apartments a USING (apartment_id) WHERE a.apartment_code = ? ORDER BY s.stocking_id DESC LIMIT 1', [$code]), 'box bekas kepiting mati boleh ditebar lagi; entri baru = web');
        $this->assertSame(1, (int) $this->scalar("SELECT count(*) FROM xxt_audit_trail WHERE table_name = 'crab_stockings'"));

        [$status, $json] = $this->act('post', 'input-manual/tebar', $body);
        $this->assertSame([409, 'APARTMENT_OCCUPIED'], [$status, $json['error_code']], 'F-14: box terisi menolak tebar kedua');
    }

    public function testFieldEntryValidationAndRules(): void
    {
        [$status, $json] = $this->act('post', 'input-manual/tebar', ['apt' => $this->box(false), 'weightG' => '500', 'costIdr' => '0', 'date' => '2999-01-01']);
        $this->assertSame([422, 'VALIDATION'], [$status, $json['error_code']]);
        $this->assertSame(['weightG', 'costIdr'], array_keys($json['data']['errors']));

        $quarantine = $this->scalar("SELECT a.apartment_code FROM crab_apartments a JOIN crab_racks r USING (rack_id) WHERE r.is_quarantine AND a.apartment_status = 'EMPTY' LIMIT 1");
        $this->assertSame('QUARANTINE_BOX', $this->act('post', 'input-manual/tebar', ['apt' => $quarantine, 'weightG' => '60', 'costIdr' => '4500', 'date' => date('Y-m-d')])[1]['error_code']);
        $this->assertSame('APARTMENT_EMPTY', $this->act('post', 'input-manual/bobot', ['apt' => $this->box(false), 'weightG' => '90', 'date' => date('Y-m-d')])[1]['error_code']);
        $this->assertSame('APARTMENT_NOT_FOUND', $this->act('post', 'input-manual/bobot', ['apt' => 'AP-9999', 'weightG' => '90', 'date' => date('Y-m-d')])[1]['error_code']);
        $this->assertSame('VALIDATION', $this->act('post', 'input-manual/mortalitas', ['apt' => $this->box(true), 'cause' => 'Lainnya'])[1]['error_code']);
    }

    public function testWeightOncePerDayAndDeathEmptiesBox(): void
    {
        $code = $this->box(true);
        $this->assertSame(200, $this->act('post', 'input-manual/bobot', ['apt' => $code, 'weightG' => '120.5', 'date' => date('Y-m-d')])[0]);
        $this->assertSame('WEIGHT_EXISTS', $this->act('post', 'input-manual/bobot', ['apt' => $code, 'weightG' => '121', 'date' => date('Y-m-d')])[1]['error_code']);

        [$status] = $this->act('post', 'input-manual/mortalitas', ['apt' => $code, 'cause' => 'Penyakit']);
        $this->assertSame(200, $status);
        $this->assertSame('EMPTY', $this->scalar('SELECT apartment_status FROM crab_apartments WHERE apartment_code = ?', [$code]));
        $this->assertEqualsWithDelta(120.5, (float) $this->scalar('SELECT m.estimated_weight_g FROM crab_mortalities m JOIN crab_apartments a USING (apartment_id) WHERE a.apartment_code = ?', [$code]), 1e-6);
    }

    public function testWaterCheckOncePerWeekAndFlagsOutOfRange(): void
    {
        $this->db->query("DELETE FROM crab_water_quality_logs WHERE iso_week = ?", [date('o-\WW')]);
        [$status, $json] = $this->act('post', 'input-manual/air', ['rack' => 'B', 'temp' => '28', 'sal' => '20', 'do' => '3.1', 'ph' => '7.8']);
        $this->assertSame(200, $status);
        $this->assertStringContainsString('di luar ambang', $json['message']);
        $this->assertSame('t', $this->scalar("SELECT is_out_of_range FROM crab_water_quality_logs WHERE iso_week = ? AND device_id IS NULL", [date('o-\WW')]));
        $this->assertSame('WATER_CHECK_EXISTS', $this->act('post', 'input-manual/air', ['rack' => 'B', 'temp' => '28', 'sal' => '20', 'do' => '5', 'ph' => '7.8'])[1]['error_code']);
    }

    public function testReceiptAndAdjustmentPostToLedger(): void
    {
        $pelet = $this->scalar("SELECT item_id FROM mtl_items_all WHERE item_code = 'PKN-PELET'");
        $stock = fn (): float => (float) $this->scalar("SELECT onhand_qty FROM mtl_onhand_quantities WHERE warehouse_id = 'MSR-GUDANG' AND item_id = ?", [$pelet]);
        $before = $stock();

        [$status, $json] = $this->act('post', 'pakan/penerimaan', ['itemId' => (string) $pelet, 'qty' => '50', 'price' => '28000']);
        $this->assertSame(200, $status);
        $this->assertMatchesRegularExpression('#^Penerimaan RCV/\d{8} #', $json['message']);
        $this->assertEqualsWithDelta($before + 50, $stock(), 1e-6);
        $last = (new PageData(DevSeeder::COMPANY, DevSeeder::SITE, null, $this->db))->purchases()[0];
        $this->assertSame([substr($json['message'], 11, 12), 50.0, 'kg', 28000.0], [$last['docNo'], $last['qty'], $last['unit'], $last['price']], 'riwayat pembelian membaca buku stok');

        [$status, $json] = $this->act('post', 'penyesuaian', ['itemId' => (string) $pelet, 'physical' => '10', 'reason' => 'hitung']);
        $this->assertSame(200, $status, 'selisih dihitung server dari stok saat ini');
        $this->assertEqualsWithDelta(10, $stock(), 1e-6);
        $this->assertSame('NO_DIFFERENCE', $this->act('post', 'penyesuaian', ['itemId' => (string) $pelet, 'physical' => '10', 'reason' => 'hitung'])[1]['error_code']);
        $this->assertSame('VALIDATION', $this->act('post', 'penyesuaian', ['itemId' => (string) $pelet, 'physical' => '9', 'reason' => 'lainnya'])[1]['error_code']);

        $bibit = $this->scalar("SELECT item_id FROM mtl_items_all WHERE item_code = 'BIBIT'");
        $this->assertSame('ITEM_NOT_FOUND', $this->act('post', 'pakan/penerimaan', ['itemId' => (string) $bibit, 'qty' => '5', 'price' => '1'])[1]['error_code']);
    }

    public function testAddFeedType(): void
    {
        [$status, $json] = $this->act('post', 'pakan/jenis', ['name' => ' Udang Rebon ', 'type' => 'Segar', 'minStock' => '7.5']);
        $this->assertSame(200, $status);
        $this->assertSame('PKN-0001', $json['data']['code'], 'kode PKN-<nomor> pertama; kode seed bukan angka');
        $this->assertSame(['Udang Rebon', 'FEED', 'segar', 'KG', '7.500000'], array_values($this->db->query(
            "SELECT item_name, item_category, item_type, primary_uom_code, min_stock_qty FROM mtl_items_all WHERE item_code = 'PKN-0001'",
        )->getRowArray()));
        $this->assertSame('ITEM_EXISTS', $this->act('post', 'pakan/jenis', ['name' => 'udang rebon', 'minStock' => '0'])[1]['error_code']);
        $this->assertSame('VALIDATION', $this->act('post', 'pakan/jenis', ['name' => '  ', 'minStock' => '0'])[1]['error_code']);
        $this->assertSame('pakan', \App\Libraries\MenuAccess::pageForPath('crab/ajax/pakan/jenis'), 'ikut hak menu pakan.stok (Input)');
    }

    public function testRemoveFeedType(): void
    {
        $id = $this->act('post', 'pakan/jenis', ['name' => 'Cacing', 'minStock' => '0'])[1]['data']['code'];
        $id = $this->scalar('SELECT item_id FROM mtl_items_all WHERE item_code = ?', [$id]);
        [$status, $json] = $this->act('delete', "pakan/jenis/{$id}");
        $this->assertSame([200, 'Pakan Cacing dihapus'], [$status, $json['message']]);
        $this->assertSame('f', $this->scalar('SELECT enabled_flag FROM mtl_items_all WHERE item_id = ?', [$id]), 'soft delete; riwayat tetap');
        $this->assertSame('ITEM_NOT_FOUND', $this->act('delete', "pakan/jenis/{$id}")[1]['error_code']);
        $this->assertSame(200, $this->act('post', 'pakan/jenis', ['name' => 'cacing', 'minStock' => '0'])[0], 'nama boleh dipakai lagi setelah dihapus');

        $stocked = $this->scalar("SELECT o.item_id FROM mtl_onhand_quantities o JOIN mtl_items_all i USING (item_id) WHERE i.item_category = 'FEED' AND o.onhand_qty > 0 LIMIT 1");
        $this->assertSame('ITEM_HAS_STOCK', $this->act('delete', "pakan/jenis/{$stocked}")[1]['error_code']);
        $this->assertSame('t', $this->scalar('SELECT enabled_flag FROM mtl_items_all WHERE item_id = ?', [$stocked]));
    }

    public function testRackAndBoxRules(): void
    {
        $count  = fn (): int => (int) $this->scalar("SELECT apartment_count FROM crab_batch_headers_all WHERE document_status = 'ACTIVE'");
        $before = $count();
        $max    = fn (): int => (int) $this->scalar("SELECT max(substring(apartment_code FROM 4)::int) FROM crab_apartments");

        [$status, $json] = $this->act('post', 'rak', ['code' => 'e']);
        $this->assertSame([200, 'Rak E ditambahkan'], [$status, $json['message']]);
        $this->assertSame('RACK_EXISTS', $this->act('post', 'rak', ['code' => 'E'])[1]['error_code']);
        $this->assertSame('VALIDATION', $this->act('post', 'rak', ['code' => 'a b'])[1]['error_code']);
        $this->assertSame(200, $this->act('patch', 'rak/E', ['note' => 'Dekat pintu'])[0]);

        $this->assertSame('QUARANTINE_RATIO', $this->act('post', 'rak/E/box', ['count' => '10'])[1]['error_code'], '36 karantina dari 370 box < 37');
        $first = $max() + 1;
        [$status, $json] = $this->act('post', 'rak/Karantina/box', ['count' => '2']);
        $this->assertSame([200, sprintf('AP-%04d', $first)], [$status, $json['data']['from']]);
        $this->assertSame(200, $this->act('post', 'rak/E/box', ['count' => '10'])[0]);
        $this->assertSame($before + 12, $count(), 'box baru ikut batch berjalan');
        $this->assertSame('RACK_FULL', $this->act('post', 'rak/E/box', ['count' => '81'])[1]['error_code']);

        $last = sprintf('AP-%04d', $max());
        $this->assertSame(200, $this->act('delete', "rak/box/{$last}")[0]);
        $this->assertSame('APARTMENT_NOT_FOUND', $this->act('delete', "rak/box/{$last}")[1]['error_code']);
        $this->assertSame(200, $this->act('post', 'rak/E/box', ['count' => '1'])[0]);
        $this->assertSame(sprintf('AP-%04d', (int) substr($last, 3) + 1), sprintf('AP-%04d', $max()), 'kode box terhapus tidak dipakai ulang');

        $this->assertSame('APARTMENT_OCCUPIED', $this->act('delete', 'rak/box/' . $this->box(true))[1]['error_code']);
        $this->assertSame('RACK_NOT_EMPTY', $this->act('delete', 'rak/A')[1]['error_code']);
        $this->assertSame(200, $this->act('delete', 'rak/E')[0]);
        $this->assertSame($before + 2, $count());
        $this->assertSame('RACK_NOT_FOUND', $this->act('patch', 'rak/E', ['note' => 'x'])[1]['error_code']);
    }

    public function testQuarantineMoveAndBack(): void
    {
        $code = $this->box(true);
        [$status, $json] = $this->act('patch', 'budidaya/karantina', ['apt' => $code]);
        $this->assertSame(200, $status);
        $to = $json['data']['to'];
        $this->assertSame('t', $this->scalar('SELECT r.is_quarantine FROM crab_apartments a JOIN crab_racks r USING (rack_id) WHERE a.apartment_code = ?', [$to]));
        $this->assertSame(['EMPTY', 'QUARANTINE'], [$this->scalar('SELECT apartment_status FROM crab_apartments WHERE apartment_code = ?', [$code]), $this->scalar('SELECT apartment_status FROM crab_apartments WHERE apartment_code = ?', [$to])]);
        $this->assertNull($this->scalar('SELECT t.device_id FROM crab_apartment_transfers t ORDER BY transfer_id DESC LIMIT 1'));

        [$status, $json] = $this->act('patch', 'budidaya/karantina', ['apt' => $to]);
        $this->assertSame(200, $status, 'kembali ke box produksi kosong');
        $this->assertSame('f', $this->scalar('SELECT r.is_quarantine FROM crab_apartments a JOIN crab_racks r USING (rack_id) WHERE a.apartment_code = ?', [$json['data']['to']]));
        $this->assertSame('APARTMENT_EMPTY', $this->act('patch', 'budidaya/karantina', ['apt' => $to])[1]['error_code']);
    }

    public function testBatchCreateAndStart(): void
    {
        $this->assertSame('VALIDATION', $this->act('post', 'budidaya', ['name' => 'Batch Uji', 'days' => '10'])[1]['error_code']);
        [$status, $json] = $this->act('post', 'budidaya', ['name' => 'Batch Uji', 'days' => '30']);
        $this->assertSame(200, $status);
        $num = $json['data']['batch'];
        $this->assertSame('BATCH_ACTIVE_EXISTS', $this->act('patch', 'budidaya/mulai', ['batch' => $num])[1]['error_code']);

        $this->db->query("UPDATE crab_batch_headers_all SET document_status = 'CLOSED', close_date = CURRENT_DATE WHERE document_status = 'ACTIVE'");
        $this->db->query("UPDATE crab_apartments SET enabled_flag = false WHERE apartment_code IN (SELECT a.apartment_code FROM crab_apartments a JOIN crab_racks r USING (rack_id) WHERE r.is_quarantine ORDER BY 1 LIMIT 1)");
        $this->assertSame('QUARANTINE_RATIO', $this->act('patch', 'budidaya/mulai', ['batch' => $num])[1]['error_code'], '35 dari 359 < 36');
        $this->db->query('UPDATE crab_apartments SET enabled_flag = true');

        [$status, $json] = $this->act('patch', 'budidaya/mulai', ['batch' => $num]);
        $this->assertSame([200, 360], [$status, $json['data']['boxes']]);
        $b = $this->db->query('SELECT * FROM crab_batch_headers_all WHERE batch_num = ?', [$num])->getRowArray();
        $this->assertSame(['ACTIVE', date('Y-m-d'), '360'], [$b['document_status'], $b['start_date'], $b['apartment_count']]);
        $this->assertSame('t', $this->scalar('SELECT is_virtual_warehouse FROM hr_organization_io WHERE warehouse_id = ?', [$b['virtual_warehouse_id']]));
        $this->assertSame(360, (int) $this->scalar('SELECT count(*) FROM crab_batch_apartments WHERE batch_header_id = ?', [$b['batch_header_id']]));
        $this->assertSame('BATCH_NOT_DRAFT', $this->act('patch', 'budidaya/mulai', ['batch' => $num])[1]['error_code']);
    }

    public function testFarmProfileAndThresholds(): void
    {
        $this->assertSame(200, $this->act('patch', 'profil', ['name' => 'Muara Sari Dua', 'owner' => 'Hendra', 'location' => 'Tarakan'], 'NADIA')[0], 'manajer punya Ubah profil.pengaturan');
        $this->assertSame('Muara Sari Dua', $this->scalar('SELECT site_name FROM hr_organization_units WHERE site_id = ?', [DevSeeder::SITE]));
        $this->assertSame('VALIDATION', $this->act('patch', 'profil', ['name' => '', 'owner' => 'x', 'location' => 'y'])[1]['error_code']);

        $t = ['tempMin' => '25', 'tempMax' => '31', 'salMin' => '14', 'salMax' => '29', 'doMin' => '4.5'];
        $this->assertSame(200, $this->act('patch', 'profil/ambang', $t)[0]);
        $this->assertEquals(['tempMin' => 25.0, 'tempMax' => 31.0, 'salMin' => 14.0, 'salMax' => 29.0, 'doMin' => 4.5], (new PageData(DevSeeder::COMPANY, DevSeeder::SITE, null, $this->db))->thresholds());
        [$status, $json] = $this->act('patch', 'profil/ambang', ['tempMin' => '31'] + $t);
        $this->assertSame([422, ['tempMin']], [$status, array_keys($json['data']['errors'])]);
    }

    public function testWorkersAndRoleChange(): void
    {
        $workers = fn (): array => array_column((new PageData(DevSeeder::COMPANY, DevSeeder::SITE, null, $this->db))->workers(), null, 'id');
        $add     = fn (array $b, string $user = 'HENDRA'): array => $this->act('post', 'peran/akun', $b + ['role' => 'CRAB_WORKER', 'password' => 'pekerja1234', 'rack' => 'A'], $user);
        [$status, $json] = $add(['name' => 'Budi Santoso', 'email' => 'budi@muarasari.id']);
        $this->assertSame([200, 'BUDI'], [$status, $json['data']['id']]);
        $this->assertSame('BUDI2', $add(['name' => 'budi', 'email' => 'budi2@muarasari.id', 'rack' => ''])[1]['data']['id'], 'id unik; rak boleh menyusul');
        $this->assertSame([['A'], []], [$workers()['BUDI']['racks'], $workers()['BUDI2']['racks']]);
        $this->assertSame('RACK_NOT_FOUND', $add(['name' => 'Joko', 'email' => 'joko@muarasari.id', 'rack' => 'ZZ'])[1]['error_code']);
        $this->assertSame([403, 'FORBIDDEN'], [$add(['name' => 'Joko', 'email' => 'joko@muarasari.id'], 'NADIA')[0], 'FORBIDDEN']);
        $this->assertSame('worker', (new UserAuth())->attempt('budi@muarasari.id', 'pekerja1234')['role'], 'kredensial tersimpan; web menolak peran pekerja, aplikasi mobile memakainya');

        $this->assertSame(200, $this->act('patch', 'peran/pekerja/BUDI', ['racks' => ['B', 'C']])[0]);
        $this->assertSame(['B', 'C'], $workers()['BUDI']['racks']);
        $this->assertSame(200, $this->act('patch', 'peran/pekerja/BUDI', ['active' => false])[0]);
        $this->assertFalse($workers()['BUDI']['active']);
        $this->assertSame('SELF_ACTIVE', $this->act('patch', 'peran/akun/HENDRA', ['active' => false])[1]['error_code']);
        $this->assertSame('VALIDATION', $this->act('patch', 'peran/pekerja/BUDI', ['racks' => 'A'])[1]['error_code']);

        $this->assertSame('SELF_ROLE', $this->act('patch', 'peran/akun/HENDRA', ['responsibility' => 'CRAB_MANAGER'])[1]['error_code']);
        $this->assertSame('VALIDATION', $this->act('patch', 'peran/akun/BUDI', ['responsibility' => 'ROOT'])[1]['error_code']);

        // Peran lain yang diberi hak akun tetap tidak bisa menurunkan owner terakhir.
        $this->db->table('fnd_resp_role')->insert(['responsibility_id' => 'CRAB_MANAGER', 'app_id' => 'CRAB', 'menu_id' => 'profil', 'sub_menu_id' => 'akun', 'flag_read' => true, 'flag_edit' => true]);
        MenuAccess::forget();
        $this->assertSame('LAST_OWNER', $this->act('patch', 'peran/akun/HENDRA', ['responsibility' => 'CRAB_MANAGER'], 'NADIA')[1]['error_code']);

        $this->assertSame(200, $this->act('patch', 'peran/akun/NADIA', ['responsibility' => 'CRAB_WORKER'])[0]);
        $this->assertSame('CRAB_WORKER', $this->scalar("SELECT responsibility_id FROM fnd_resp_groups WHERE user_id = 'NADIA' AND end_date IS NULL"));
    }

    /** Pengguna web owner/manajer: bisa masuk; email unik; owner aktif terakhir tetap ada; akun tanpa email tidak naik ke peran web. */
    public function testWebAccountsAndStatus(): void
    {
        $add = fn (array $b, string $user = 'HENDRA'): array => $this->act('post', 'peran/akun', $b + ['name' => 'Rina Kusuma', 'email' => ' Rina@MuaraSari.id ', 'role' => 'CRAB_MANAGER', 'password' => 'rahasia123'], $user);
        [$status, $json] = $add([]);
        $this->assertSame([200, 'RINA', 'Akun Rina Kusuma ditambahkan'], [$status, $json['data']['id'], $json['message']]);
        $this->assertSame('manager', (new UserAuth())->attempt('rina@muarasari.id', 'rahasia123')['role'], 'langsung bisa masuk web');
        $this->assertSame('EMAIL_EXISTS', $add(['email' => 'hendra@muarasari.id'])[1]['error_code']);
        $this->assertSame('VALIDATION', $add(['email' => 'x@y.id', 'role' => 'ROOT'])[1]['error_code']);
        $this->assertSame('VALIDATION', $add(['email' => 'x@y.id', 'password' => 'sembilan9'])[1]['error_code'], 'minimal 10 karakter');
        $this->assertSame(403, $add(['email' => 'x@y.id'], 'NADIA')[0]);

        // Akun lama tanpa email (sebelum form pengguna punya email) tidak bisa naik ke peran web.
        $this->db->table('fnd_user')->insert(['user_id' => 'JOKO', 'user_name' => 'Joko', 'user_password' => '!x']);
        $this->db->table('fnd_resp_groups')->insert(['user_id' => 'JOKO', 'responsibility_id' => 'CRAB_WORKER']);
        $this->db->table('fnd_user_org')->insert(['user_id' => 'JOKO', 'company_id' => DevSeeder::COMPANY, 'site_id' => DevSeeder::SITE]);
        $this->assertSame('NO_LOGIN', $this->act('patch', 'peran/akun/JOKO', ['responsibility' => 'CRAB_MANAGER'])[1]['error_code']);

        // Owner kedua yang nonaktif tidak dihitung: owner aktif terakhir tetap tidak bisa dinonaktifkan atau diturunkan.
        $this->assertSame(200, $this->act('patch', 'peran/akun/RINA', ['responsibility' => 'CRAB_OWNER'])[0]);
        [$status, $json] = $this->act('patch', 'peran/akun/RINA', ['active' => false]);
        $this->assertSame([200, 'Rina Kusuma dinonaktifkan'], [$status, $json['message']]);
        $this->assertNull((new UserAuth())->sessionUser('RINA'), 'sesi berakhir');
        $this->db->table('fnd_resp_role')->insert(['responsibility_id' => 'CRAB_MANAGER', 'app_id' => 'CRAB', 'menu_id' => 'profil', 'sub_menu_id' => 'akun', 'flag_read' => true, 'flag_edit' => true]);
        MenuAccess::forget();
        $this->assertSame('LAST_OWNER', $this->act('patch', 'peran/akun/HENDRA', ['active' => false], 'NADIA')[1]['error_code']);
        $this->assertSame('LAST_OWNER', $this->act('patch', 'peran/akun/HENDRA', ['responsibility' => 'CRAB_MANAGER'], 'NADIA')[1]['error_code']);
        $this->assertSame(200, $this->act('patch', 'peran/akun/RINA', ['active' => true])[0]);
        $this->assertSame(200, $this->act('patch', 'peran/akun/HENDRA', ['active' => false], 'NADIA')[0], 'owner aktif lain ada');
    }

    public function testQrLabelsAndScanRedirect(): void
    {
        $result = $this->withSession(['user' => ['user_id' => 'HENDRA']])->get('/crab/ajax/qr', ['rack' => 'Karantina']);
        $labels = json_decode($result->getJSON(), true)['labels'];
        $this->assertCount(36, $labels);
        $this->assertSame('Karantina', $labels[0]['rack']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $labels[0]['src']);
        $this->assertStringContainsString('<svg', base64_decode(substr($labels[0]['src'], 26), true));
        $this->assertNotSame($labels[0]['src'], $labels[1]['src'], 'tiap label beda');
        $this->assertLessThan(strlen($labels[0]['src']) * 1.2, strlen(end($labels)['src']), 'label terakhir tidak menumpuk isi label sebelumnya');
        $this->assertCount(360, json_decode($this->withSession(['user' => ['user_id' => 'HENDRA']])->get('/crab/ajax/qr')->getJSON(), true)['labels']);

        $redirect = $this->withSession(['user' => ['user_id' => 'HENDRA']])->get('/a/ap-0001');
        $this->assertSame(site_url('beranda?apt=AP-0001'), $redirect->getRedirectUrl());
    }

    /** Hak dari metode HTTP: manajer tanpa profil.akun ditolak di aksi akun; tambak lain tidak bisa menyentuh box tambak ini. */
    public function testRightsAndTenantOnWrites(): void
    {
        $this->db->table('fnd_resp_role')->where(['responsibility_id' => 'CRAB_MANAGER', 'menu_id' => 'catatan', 'sub_menu_id' => 'manual'])->update(['flag_insert' => false]);
        [$status, $json] = $this->act('post', 'input-manual/bobot', ['apt' => $this->box(true), 'weightG' => '90', 'date' => date('Y-m-d')], 'NADIA');
        $this->assertSame([403, 'FORBIDDEN'], [$status, $json['error_code']]);

        $site = ['company_id' => DevSeeder::COMPANY, 'site_id' => 'TAMBAK2'];
        $this->db->table('hr_organization_units')->insert($site + ['site_name' => 'Tambak Dua']);
        $this->db->table('fnd_user')->insert(['user_id' => 'OWNER2', 'user_name' => 'Pemilik Dua', 'user_password' => 'x']);
        $this->db->table('fnd_resp_groups')->insert(['user_id' => 'OWNER2', 'responsibility_id' => 'CRAB_OWNER']);
        $this->db->table('fnd_user_org')->insert($site + ['user_id' => 'OWNER2']);
        $code = $this->box(true);
        $this->assertSame('NO_ACTIVE_BATCH', $this->act('post', 'input-manual/air', ['rack' => 'A', 'temp' => '28', 'sal' => '20', 'do' => '5', 'ph' => '7.8'], 'OWNER2')[1]['error_code']);
        $this->assertSame('APARTMENT_NOT_FOUND', $this->act('post', 'input-manual/mortalitas', ['apt' => $code, 'cause' => 'Penyakit'], 'OWNER2')[1]['error_code']);
        $this->assertSame('GROWING', $this->scalar('SELECT c.cycle_status FROM crab_cycles c JOIN crab_apartments a USING (apartment_id) WHERE a.apartment_code = ? ORDER BY c.cycle_id DESC LIMIT 1', [$code]));
        $this->assertSame('USER_NOT_FOUND', $this->act('patch', 'peran/akun/NADIA', ['responsibility' => 'CRAB_WORKER'], 'OWNER2')[1]['error_code']);
        $this->assertSame('USER_NOT_FOUND', $this->act('patch', 'peran/akun/ANDI', ['active' => false], 'OWNER2')[1]['error_code']);
        $this->assertSame('RACK_NOT_FOUND', $this->act('delete', 'rak/A', [], 'OWNER2')[1]['error_code']);
    }

    public function testScheduleChangeRegeneratesFutureTasks(): void
    {
        $user     = ['user_id' => 'SYSTEM', 'company_id' => DevSeeder::COMPANY, 'site_id' => DevSeeder::SITE];
        $tomorrow = date('Y-m-d', strtotime('+1 day'));
        (new \App\Services\Crab\TaskService($user, $this->db))->generate(date('Y-m-d'));
        (new \App\Services\Crab\TaskService($user, $this->db))->generate($tomorrow);
        $batch  = $this->scalar("SELECT batch_num FROM crab_batch_headers_all WHERE document_status = 'ACTIVE'");
        $expect = $this->scalar("SELECT max(expected_harvest_date)::text FROM crab_cycles WHERE cycle_status = 'GROWING'");
        $today  = $this->scalar("SELECT h.due_time::text FROM crab_task_headers h JOIN crab_task_templates t USING (template_id) WHERE t.template_code = 'FEEDING' AND h.due_date = CURRENT_DATE");

        [$status] = $this->act('patch', 'budidaya/jadwal', ['batch' => $batch, 'days' => 32, 'feedTime' => '07:30', 'waterWeekday' => 3, 'seedCost' => 4000]);
        $this->assertSame(200, $status);
        $this->assertSame(['32', '07:30:00', '3', '4000.00'], array_values($this->db->query('SELECT duration_days::text, feed_time::text, water_check_weekday::text, seed_unit_cost::text FROM crab_batch_headers_all WHERE batch_num = ?', [$batch])->getRowArray()));
        $this->assertSame('07:30:00', $this->scalar("SELECT h.due_time::text FROM crab_task_headers h JOIN crab_task_templates t USING (template_id) WHERE t.template_code = 'FEEDING' AND h.due_date = ?", [$tomorrow]));
        $this->assertSame($today, $this->scalar("SELECT h.due_time::text FROM crab_task_headers h JOIN crab_task_templates t USING (template_id) WHERE t.template_code = 'FEEDING' AND h.due_date = CURRENT_DATE"), 'tugas hari ini tidak diubah');
        $this->assertSame($expect, $this->scalar("SELECT max(expected_harvest_date)::text FROM crab_cycles WHERE cycle_status = 'GROWING'"), 'siklus berjalan tidak diubah');
        $this->db->table('fnd_resp_role')->where(['responsibility_id' => 'CRAB_MANAGER', 'menu_id' => 'budidaya', 'sub_menu_id' => 'batch'])->update(['flag_edit' => false]);
        MenuAccess::forget();
        $this->assertSame([403, 'FORBIDDEN'], [$this->act('patch', 'budidaya/jadwal', ['batch' => $batch, 'days' => 30], 'NADIA')[0], 'FORBIDDEN']);
    }

    public function testScheduleDurationRange(): void
    {
        $batch = $this->scalar("SELECT batch_num FROM crab_batch_headers_all WHERE document_status = 'ACTIVE'");
        $this->assertSame(422, $this->act('patch', 'budidaya/jadwal', ['batch' => $batch, 'days' => 14])[0]);
        $this->assertSame(422, $this->act('patch', 'budidaya/jadwal', ['batch' => $batch, 'days' => 30, 'waterWeekday' => 8])[0]);
        $this->assertSame(422, $this->act('patch', 'budidaya/jadwal', ['batch' => $batch, 'days' => 30, 'feedTime' => '25:00'])[0]);
        $closed = $this->scalar("SELECT batch_num FROM crab_batch_headers_all WHERE document_status = 'CLOSED'");
        $this->assertSame('BATCH_CLOSED', $this->act('patch', 'budidaya/jadwal', ['batch' => $closed, 'days' => 30])[1]['error_code']);
    }
}
