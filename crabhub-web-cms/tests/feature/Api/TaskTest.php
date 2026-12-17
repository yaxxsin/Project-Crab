<?php

use App\Database\Seeds\DevSeeder;
use App\Libraries\MenuAccess;
use App\Services\Crab\TaskService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\ApiTestTrait;

/**
 * Fase 17: tugas harian dari HP: daftar, centang sub-tugas, selesaikan (foto wajib, F-20).
 *
 * @internal
 */
final class TaskTest extends CIUnitTestCase
{
    use ApiTestTrait;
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
        (new TaskService(['user_id' => 'SYSTEM', 'company_id' => DevSeeder::COMPANY, 'site_id' => DevSeeder::SITE], $this->db))->generate(date('Y-m-d'));
    }

    protected function tearDown(): void
    {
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

    private function task(string $code): int
    {
        return (int) $this->scalar('SELECT h.task_header_id FROM crab_task_headers h JOIN crab_task_templates t USING (template_id) WHERE t.template_code = ? AND h.due_date = CURRENT_DATE', [$code]);
    }

    private function send(string $endpoint, string $ref, array $payload, string $user = 'RUDI'): array
    {
        return $this->api('post', $endpoint, ['client_reference_id' => $ref, 'schema_version' => 1, 'captured_at' => date('Y-m-d H:i:s'), 'payload' => $payload], $user);
    }

    /** Centang semua line tugas. */
    private function checkAll(int $task, string $prefix): void
    {
        foreach ($this->db->query('SELECT r.rack_code, l.step_key FROM crab_task_lines l LEFT JOIN crab_racks r USING (rack_id) WHERE l.task_header_id = ?', [$task])->getResultArray() as $i => $l) {
            $this->assertSame(200, $this->send('task-line', "{$prefix}-{$i}", ['task_header_id' => $task, 'rack_code' => $l['rack_code'], 'step_key' => $l['step_key']])[0]);
        }
    }

    public function testTasksSortedMineFirst(): void
    {
        [$status, $json] = $this->api('get', 'tasks?date=' . date('Y-m-d'));
        $this->assertSame(200, $status);
        $mine = array_column($json['data']['tasks'], 'is_mine');
        $this->assertCount(6, $mine);
        $this->assertTrue($mine[0]);
        $sorted = $mine;
        rsort($sorted);
        $this->assertSame($sorted, $mine);
        $this->assertSame(422, $this->api('get', 'tasks?date=kemarin')[0]);
    }

    public function testTaskLineIdempotentAcrossWorkers(): void
    {
        $task = $this->task('FILTER');
        [$s1, $j1] = $this->send('task-line', 'tl-1', ['task_header_id' => $task, 'rack_code' => 'A']);
        [$s2, $j2] = $this->send('task-line', 'tl-2', ['task_header_id' => $task, 'rack_code' => 'A'], 'SITI');
        $this->assertSame([200, 200], [$s1, $s2]);
        $this->assertSame($j1['data']['target_id'], $j2['data']['target_id']);
        $this->assertSame('RUDI', $this->scalar('SELECT done_by FROM crab_task_lines WHERE task_line_id = ?', [$j1['data']['target_id']]));
        $this->assertSame('IN_PROGRESS', $this->scalar('SELECT task_status FROM crab_task_headers WHERE task_header_id = ?', [$task]));
        $this->assertSame(404, $this->send('task-line', 'tl-3', ['task_header_id' => $task, 'rack_code' => 'ZZ'])[0]);
    }

    public function testCompleteNeedsAllLines(): void
    {
        $task = $this->task('MORT_CHECK');
        $this->send('task-line', 'tl-4', ['task_header_id' => $task, 'rack_code' => 'A']);
        [$status, $json] = $this->send('task-complete', 'tc-1', ['task_header_id' => $task]);
        $this->assertSame([422, 'SUBTASKS_INCOMPLETE'], [$status, $json['error_code']]);
    }

    public function testCompleteNeedsPhotoWhenRequired(): void
    {
        $task = $this->task('FEEDING');
        $this->checkAll($task, 'fl');
        [$status, $json] = $this->send('task-complete', 'tc-2', ['task_header_id' => $task]);
        $this->assertSame([422, 'PHOTO_REQUIRED'], [$status, $json['error_code']]);
        $this->db->table('crab_evidences')->insert(['company_id' => DevSeeder::COMPANY, 'site_id' => DevSeeder::SITE, 'source_doc_type' => 'TASK', 'source_doc_id' => $task,
            'sha256' => str_repeat('a', 64), 'captured_at' => date('Y-m-d H:i:s'), 'client_reference_id' => 'ev-x']);
        [$status, $json] = $this->send('task-complete', 'tc-3', ['task_header_id' => $task]);
        $this->assertSame([200, 'POSTED'], [$status, $json['data']['sync_status']]);
        $this->assertSame(['DONE', 't', 'tc-3', 'RUDI'], array_values($this->db->query('SELECT task_status, evidence_pending, completion_client_ref, completed_by FROM crab_task_headers WHERE task_header_id = ?', [$task])->getRowArray()));
    }

    public function testCompleteWithoutPhotoTemplate(): void
    {
        $task = $this->task('CLOSING');
        $this->checkAll($task, 'cl');
        $this->assertSame(200, $this->send('task-complete', 'tc-4', ['task_header_id' => $task])[0]);
        $this->assertSame(['DONE', 'f', 'OK'], array_values($this->db->query('SELECT task_status, evidence_pending, sync_flag FROM crab_task_headers WHERE task_header_id = ?', [$task])->getRowArray()));
    }

    public function testMissedTaskCompletesLate(): void
    {
        $task = $this->task('CLOSING');
        $this->db->query("UPDATE crab_task_headers SET task_status = 'MISSED' WHERE task_header_id = ?", [$task]);
        $this->checkAll($task, 'ms');
        $this->assertSame(200, $this->send('task-complete', 'tc-5', ['task_header_id' => $task])[0]);
        $this->assertSame(['DONE', 'LATE'], array_values($this->db->query('SELECT task_status, sync_flag FROM crab_task_headers WHERE task_header_id = ?', [$task])->getRowArray()));
    }

    public function testOtherSiteTask404(): void
    {
        $site = ['company_id' => DevSeeder::COMPANY, 'site_id' => 'TAMBAK2'];
        $this->db->table('hr_organization_units')->insert($site + ['site_name' => 'Tambak Dua']);
        $this->db->table('fnd_user')->insert(['user_id' => 'WORKER2', 'user_name' => 'Pekerja Dua', 'user_password' => 'x']);
        $this->db->table('fnd_resp_groups')->insert(['user_id' => 'WORKER2', 'responsibility_id' => 'CRAB_WORKER']);
        $this->db->table('fnd_user_org')->insert($site + ['user_id' => 'WORKER2']);
        $task = $this->task('FILTER');
        $this->assertSame(404, $this->send('task-line', 'o-1', ['task_header_id' => $task, 'rack_code' => 'A'], 'WORKER2')[0]);
        $this->assertSame(404, $this->send('task-complete', 'o-2', ['task_header_id' => $task], 'WORKER2')[0]);
        $this->assertSame([], $this->api('get', 'tasks?date=' . date('Y-m-d'), [], 'WORKER2')[1]['data']['tasks']);
    }
}
