<?php

use App\Database\Seeds\DevSeeder;
use App\Libraries\MenuAccess;
use App\Services\Crab\TaskService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\ApiTestTrait;

/**
 * Fase 18: foto bukti (F-20): metadata lewat sync, unggah berkas dengan cek integritas, arsip GDrive (driver log), lihat privat.
 *
 * @internal
 */
final class EvidenceTest extends CIUnitTestCase
{
    use ApiTestTrait;
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $refresh     = true;
    protected $migrateOnce = true;
    protected $seedOnce    = true;
    protected $namespace   = null;
    protected $seed        = DevSeeder::class;

    private int $task;

    /** @var list<string> berkas yang dibuat tes */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        MenuAccess::forget();
        $this->db->transBegin();
        (new TaskService(['user_id' => 'SYSTEM', 'company_id' => DevSeeder::COMPANY, 'site_id' => DevSeeder::SITE], $this->db))->generate(date('Y-m-d'));
        $this->task = (int) $this->scalar("SELECT h.task_header_id FROM crab_task_headers h JOIN crab_task_templates t USING (template_id) WHERE t.template_code = 'FEEDING' AND h.due_date = CURRENT_DATE");
    }

    protected function tearDown(): void
    {
        foreach ($this->db->query("SELECT local_path FROM crab_evidences WHERE local_path IS NOT NULL")->getResultArray() as $r) {
            @unlink(WRITEPATH . $r['local_path']);
        }
        foreach ($this->files as $f) {
            @unlink($f);
        }
        service('superglobals')->setFilesArray([]);
        if ($this->db->transDepth > 0) {
            $this->db->transRollback();
        }
        $this->db->resetTransStatus();
        parent::tearDown();
    }

    private function scalar(string $sql, array $binds = []): mixed
    {
        return array_values($this->db->query($sql, $binds)->getRowArray() ?? [null])[0];
    }

    private function jpeg(int $pad = 100): string
    {
        $f = tempnam(sys_get_temp_dir(), 'evd');
        file_put_contents($f, "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00" . str_repeat("\x00", $pad) . "\xFF\xD9");

        return $this->files[] = $f;
    }

    private function png(): string
    {
        $f = tempnam(sys_get_temp_dir(), 'evd');
        file_put_contents($f, "\x89PNG\r\n\x1a\n\x00\x00\x00\x0DIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x02\x00\x00\x00\x90wS\xDE" . str_repeat("\x00", 50));

        return $this->files[] = $f;
    }

    private function meta(string $ref, string $file, array $extra = [], string $user = 'RUDI'): array
    {
        return $this->api('post', 'evidence/meta', ['client_reference_id' => $ref, 'schema_version' => 1, 'captured_at' => date('Y-m-d H:i:s'), 'payload' => $extra + [
            'source_doc_type' => 'TASK', 'source_doc_id' => $this->task, 'original_file_name' => 'IMG_1.jpg',
            'sha256' => hash_file('sha256', $file), 'size_bytes' => filesize($file), 'mime_type' => 'image/jpeg',
        ]], $user);
    }

    private function upload(string $ref, string $file, string $user = 'RUDI'): array
    {
        service('superglobals')->setFilesArray(['file' => ['name' => 'IMG_1.jpg', 'type' => 'image/jpeg', 'tmp_name' => $file, 'error' => UPLOAD_ERR_OK, 'size' => filesize($file)]]);
        $result = $this->withHeaders(['X-Device-Id' => 'TEST-DEVICE', 'X-App-Build' => '1', 'Authorization' => 'Bearer ' . $this->token($user)])
            ->call('post', '/api/mobile/crab/evidence/upload', ['client_reference_id' => $ref]);

        return [$result->response()->getStatusCode(), json_decode($result->getJSON() ?: '[]', true) ?? []];
    }

    private function otherSite(): void
    {
        $site = ['company_id' => DevSeeder::COMPANY, 'site_id' => 'TAMBAK2'];
        $this->db->table('hr_organization_units')->insert($site + ['site_name' => 'Tambak Dua']);
        foreach (['WORKER2' => 'CRAB_WORKER', 'OWNER2' => 'CRAB_OWNER'] as $id => $resp) {
            $this->db->table('fnd_user')->insert(['user_id' => $id, 'user_name' => "User {$id}", 'user_password' => 'x']);
            $this->db->table('fnd_resp_groups')->insert(['user_id' => $id, 'responsibility_id' => $resp]);
            $this->db->table('fnd_user_org')->insert($site + ['user_id' => $id]);
        }
    }

    public function testMetaThenUploadReceived(): void
    {
        $file = $this->jpeg();
        $this->assertSame(200, $this->meta('ev-1', $file)[0]);
        $this->assertSame('META_ONLY', $this->scalar("SELECT upload_status FROM crab_evidences WHERE client_reference_id = 'ev-1'"));
        $this->db->query("UPDATE crab_task_headers SET evidence_pending = true WHERE task_header_id = ?", [$this->task]);
        [$status, $json] = $this->upload('ev-1', $file);
        $this->assertSame([200, 'RECEIVED'], [$status, $json['data']['upload_status']]);
        $row = $this->db->query("SELECT upload_status, gdrive_status, local_path, stored_size_bytes FROM crab_evidences WHERE client_reference_id = 'ev-1'")->getRowArray();
        $this->assertSame(['RECEIVED', 'PENDING_GDRIVE'], [$row['upload_status'], $row['gdrive_status']]);
        $this->assertMatchesRegularExpression('#^uploads/crab_evidence/PT104/MUARASARI/\d{4}/\d{2}/[0-9a-f]{32}\.jpg$#', $row['local_path']);
        $this->assertFileExists(WRITEPATH . $row['local_path']);
        $this->assertSame(filesize(WRITEPATH . $row['local_path']), (int) $row['stored_size_bytes']);
        $this->assertSame('f', $this->scalar('SELECT evidence_pending FROM crab_task_headers WHERE task_header_id = ?', [$this->task]));
    }

    public function testMetaValidation(): void
    {
        $file = $this->jpeg();
        $this->assertSame([422, 'VALIDATION'], [$this->meta('ev-v1', $file, ['sha256' => 'abc'])[0], 'VALIDATION']);
        $this->assertSame(422, $this->meta('ev-v2', $file, ['source_doc_type' => 'INVOICE'])[0]);
        $this->assertSame(422, $this->meta('ev-v3', $file, ['size_bytes' => 3000000])[0]);
        $this->assertSame(404, $this->meta('ev-v4', $file, ['source_doc_id' => 999999])[0]);
        [$status, $json] = $this->meta('ev-v5', $file, ['source_doc_type' => 'MORTALITY', 'source_doc_id' => null, 'source_client_ref' => 'belum-ada']);
        $this->assertSame([409, 'RETRY_LATER'], [$status, $json['data']['sync_status']]);
    }

    public function testUploadWithoutMeta404(): void
    {
        [$status, $json] = $this->upload('ev-none', $this->jpeg());
        $this->assertSame([404, 'EVIDENCE_META_MISSING'], [$status, $json['error_code']]);
    }

    public function testHashMismatchRejectedNoFile(): void
    {
        $file = $this->jpeg();
        $this->meta('ev-2', $file, ['sha256' => str_repeat('0', 64)]);
        [$status, $json] = $this->upload('ev-2', $file);
        $this->assertSame([422, 'EVIDENCE_HASH_MISMATCH'], [$status, $json['error_code']]);
        $this->assertSame(['META_ONLY', null], array_values($this->db->query("SELECT upload_status, local_path FROM crab_evidences WHERE client_reference_id = 'ev-2'")->getRowArray()));
        $this->assertFileDoesNotExist($file, 'berkas sementara dihapus');
    }

    public function testPngRenamedJpgRejected(): void
    {
        $file = $this->png();
        $this->meta('ev-3', $file);
        [$status, $json] = $this->upload('ev-3', $file);
        $this->assertSame([422, 'EVIDENCE_TYPE'], [$status, $json['error_code']]);
        $this->assertNull($this->scalar("SELECT local_path FROM crab_evidences WHERE client_reference_id = 'ev-3'"));
    }

    public function testTooLargeRejected(): void
    {
        $file = $this->jpeg(2097152);
        $this->meta('ev-4', $file, ['size_bytes' => 1000]);
        [$status, $json] = $this->upload('ev-4', $file);
        $this->assertSame([422, 'EVIDENCE_TOO_LARGE'], [$status, $json['error_code']]);
        $this->assertFileDoesNotExist($file);
    }

    public function testReuploadIdempotent(): void
    {
        $file = $this->jpeg();
        $this->meta('ev-5', $file);
        $copy = $this->files[] = tempnam(sys_get_temp_dir(), 'evd');
        copy($file, $copy);
        $this->upload('ev-5', $file);
        $path = $this->scalar("SELECT local_path FROM crab_evidences WHERE client_reference_id = 'ev-5'");
        [$status, $json] = $this->upload('ev-5', $copy);
        $this->assertSame([200, 'RECEIVED'], [$status, $json['data']['upload_status']]);
        $this->assertSame($path, $this->scalar("SELECT local_path FROM crab_evidences WHERE client_reference_id = 'ev-5'"));
    }

    public function testOtherSiteCannotUpload(): void
    {
        $this->otherSite();
        $file = $this->jpeg();
        $this->meta('ev-6', $file);
        $this->assertSame(404, $this->upload('ev-6', $file, 'WORKER2')[0]);
        $this->assertSame('META_ONLY', $this->scalar("SELECT upload_status FROM crab_evidences WHERE client_reference_id = 'ev-6'"));
    }

    public function testViewOtherSite404(): void
    {
        $this->otherSite();
        $file = $this->jpeg();
        $this->meta('ev-7', $file);
        $this->upload('ev-7', $file);
        $id = (int) $this->scalar("SELECT evidence_id FROM crab_evidences WHERE client_reference_id = 'ev-7'");
        $own = $this->withSession(['user' => ['user_id' => 'HENDRA']])->call('get', "/crab/evidence/{$id}/view");
        $this->assertSame(200, $own->response()->getStatusCode());
        $this->assertSame('image/jpeg', strtok($own->response()->getHeaderLine('Content-Type'), ';'));
        $this->assertStringContainsString('private', $own->response()->getHeaderLine('Cache-Control'));
        $this->assertSame(404, $this->withSession(['user' => ['user_id' => 'OWNER2']])->call('get', "/crab/evidence/{$id}/view")->response()->getStatusCode());
    }

    public function testGdriveCommandMarksUploaded(): void
    {
        $file = $this->jpeg();
        $this->meta('ev-8', $file);
        $this->upload('ev-8', $file);
        command('crab:evidence-gdrive --limit 20');
        $row = $this->db->query("SELECT gdrive_status, gdrive_file_id, gdrive_attempt_count FROM crab_evidences WHERE client_reference_id = 'ev-8'")->getRowArray();
        $this->assertSame('UPLOADED', $row['gdrive_status']);
        $this->assertStringStartsWith('log-', $row['gdrive_file_id']);
        $this->assertSame(1, (int) $row['gdrive_attempt_count']);
    }

    public function testGdriveDryRunNoChange(): void
    {
        $file = $this->jpeg();
        $this->meta('ev-9', $file);
        $this->upload('ev-9', $file);
        command('crab:evidence-gdrive --dry-run');
        $this->assertSame(['PENDING_GDRIVE', '0'], array_values($this->db->query("SELECT gdrive_status, gdrive_attempt_count::text FROM crab_evidences WHERE client_reference_id = 'ev-9'")->getRowArray()));
    }
}
