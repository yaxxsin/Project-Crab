<?php

declare(strict_types=1);

namespace App\Commands;

use App\Commands\Concerns\AdvisoryLock;
use App\Services\Crab\TaskService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** Penjadwal 00:05: tugas hari ini s.d. +3 untuk semua tambak (LLD §7). */
class CrabGenerateTasks extends BaseCommand
{
    use AdvisoryLock;

    protected $group       = 'Crab';
    protected $name        = 'crab:generate-tasks';
    protected $description = 'Buat tugas harian dari template tambak.';
    protected $usage       = 'crab:generate-tasks [--date Y-m-d] [--days 4]';

    public function run(array $params)
    {
        $date = $this->dateOption($params);
        if ($date === null) {
            CLI::error('--date harus berformat Y-m-d.');

            return EXIT_ERROR;
        }
        $days = max(1, min(14, (int) (($params['days'] ?? CLI::getOption('days')) ?? 4)));
        $ran  = $this->withLock($this->name, function () use ($date, $days): void {
            $n = 0;
            foreach ($this->sites() as $user) {
                $svc = new TaskService($user);
                for ($i = 0; $i < $days; $i++) {
                    $n += $svc->generate(date('Y-m-d', strtotime("{$date} +{$i} days")));
                }
            }
            CLI::write("{$n} tugas dibuat.");
        });
        if (! $ran) {
            CLI::write("{$this->name} sedang berjalan di proses lain; dilewati.");
        }
    }
}
