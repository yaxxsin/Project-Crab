<?php

use App\Database\Seeds\DevSeeder;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * Fase 17: penjadwal tugas (LLD §7): generate-tasks, mark-missed, ready-harvest, kunci advisory.
 *
 * @internal
 */
final class SchedulerTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $refresh     = true;
    protected $migrateOnce = true;
    protected $seedOnce    = true;
    protected $namespace   = null;
    protected $seed        = DevSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->transBegin();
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

    private function headers(string $date, ?string $template = null): int
    {
        return (int) $this->scalar(
            'SELECT count(*) FROM crab_task_headers h JOIN crab_task_templates t USING (template_id) WHERE h.due_date = ?' . ($template ? ' AND t.template_code = ?' : ''),
            $template ? [$date, $template] : [$date],
        );
    }

    public function testGenerateIdempotent(): void
    {
        $date = date('Y-m-d', strtotime('next tuesday'));
        command("crab:generate-tasks --date {$date} --days 1");
        $first = $this->headers($date);
        command("crab:generate-tasks --date {$date} --days 1");
        $this->assertSame(6, $first, '6 template harian, cek air mingguan tidak');
        $this->assertSame($first, $this->headers($date));
    }

    public function testWeeklyOnlyOnWaterWeekday(): void
    {
        $monday = date('Y-m-d', strtotime('next monday'));
        command("crab:generate-tasks --date {$monday} --days 2");
        $this->assertSame([1, 0], [$this->headers($monday, 'WATER_CHECK'), $this->headers(date('Y-m-d', strtotime($monday . ' +1 day')), 'WATER_CHECK')]);
        $this->assertSame('06:00:00', $this->scalar("SELECT h.due_time::text FROM crab_task_headers h JOIN crab_task_templates t USING (template_id) WHERE t.template_code = 'FEEDING' AND h.due_date = ?", [$monday]), 'jam pakan batch');
    }

    public function testPerRackLinesIncludeQuarantine(): void
    {
        $date = date('Y-m-d', strtotime('next tuesday'));
        command("crab:generate-tasks --date {$date} --days 1");
        $racks = (int) $this->scalar('SELECT count(DISTINCT a.rack_id) FROM crab_batch_apartments ba JOIN crab_apartments a USING (apartment_id) JOIN crab_batch_headers_all b USING (batch_header_id) WHERE b.document_status = ?', ['ACTIVE']);
        $this->assertSame($racks, (int) $this->scalar("SELECT count(*) FROM crab_task_lines l JOIN crab_task_headers h USING (task_header_id) JOIN crab_task_templates t USING (template_id) WHERE t.template_code = 'FILTER' AND h.due_date = ?", [$date]));
        $this->assertSame(1, (int) $this->scalar("SELECT count(*) FROM crab_task_lines l JOIN crab_task_headers h USING (task_header_id) JOIN crab_task_templates t USING (template_id) JOIN crab_racks r USING (rack_id) WHERE t.template_code = 'FILTER' AND h.due_date = ? AND r.is_quarantine", [$date]));
        $this->assertSame(['Pompa menyala', 'Gudang terkunci'], array_column($this->db->query("SELECT l.step_key FROM crab_task_lines l JOIN crab_task_headers h USING (task_header_id) JOIN crab_task_templates t USING (template_id) WHERE t.template_code = 'CLOSING' AND h.due_date = ? ORDER BY l.task_line_id", [$date])->getResultArray(), 'step_key'));
    }

    public function testMarkMissed(): void
    {
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        command("crab:generate-tasks --date {$yesterday} --days 2");
        command('crab:mark-missed --date ' . date('Y-m-d'));
        $this->assertSame(['MISSED'], array_column($this->db->query('SELECT DISTINCT task_status FROM crab_task_headers WHERE due_date = ?', [$yesterday])->getResultArray(), 'task_status'));
        $this->assertSame(['PENDING'], array_column($this->db->query('SELECT DISTINCT task_status FROM crab_task_headers WHERE due_date = CURRENT_DATE')->getResultArray(), 'task_status'));
    }

    public function testReadyHarvest(): void
    {
        $id = (int) $this->scalar("SELECT cycle_id FROM crab_cycles WHERE cycle_status = 'GROWING' ORDER BY cycle_id LIMIT 1");
        $this->db->query('UPDATE crab_cycles SET expected_harvest_date = CURRENT_DATE WHERE cycle_id = ?', [$id]);
        command('crab:ready-harvest --date ' . date('Y-m-d'));
        $this->assertSame('READY_HARVEST', $this->scalar('SELECT cycle_status FROM crab_cycles WHERE cycle_id = ?', [$id]));
        $this->assertSame(0, (int) $this->scalar("SELECT count(*) FROM crab_cycles WHERE cycle_status = 'READY_HARVEST' AND expected_harvest_date > CURRENT_DATE"));
        $this->assertGreaterThan(0, (int) $this->scalar("SELECT count(*) FROM crab_notifications WHERE notif_type = 'READY_HARVEST'"));
    }

    public function testLockPreventsParallelRun(): void
    {
        $c     = config('Database')->tests;
        $other = pg_connect(sprintf("host=%s port=%d dbname=%s user=%s password='%s'", $c['hostname'], $c['port'], $c['database'], $c['username'], addcslashes($c['password'], "'\\")), PGSQL_CONNECT_FORCE_NEW);
        pg_query($other, "SELECT pg_advisory_lock(hashtext('crab:generate-tasks'))");

        try {
            $date = date('Y-m-d', strtotime('next tuesday'));
            command("crab:generate-tasks --date {$date} --days 1");
            $this->assertSame(0, $this->headers($date));
        } finally {
            pg_close($other);
        }
    }
}
