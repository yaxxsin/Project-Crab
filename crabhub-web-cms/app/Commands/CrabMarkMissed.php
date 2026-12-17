<?php

declare(strict_types=1);

namespace App\Commands;

use App\Commands\Concerns\AdvisoryLock;
use App\Services\Crab\TaskService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** Penjadwal 23:55: tugas yang belum selesai → MISSED. */
class CrabMarkMissed extends BaseCommand
{
    use AdvisoryLock;

    protected $group       = 'Crab';
    protected $name        = 'crab:mark-missed';
    protected $description = 'Tandai tugas lewat waktu sebagai MISSED.';
    protected $usage       = 'crab:mark-missed [--date Y-m-d] [--time H:i]';

    public function run(array $params)
    {
        $date = $this->dateOption($params);
        if ($date === null) {
            CLI::error('--date harus berformat Y-m-d.');

            return EXIT_ERROR;
        }
        $time = (string) (($params['time'] ?? CLI::getOption('time')) ?? date('H:i'));
        $ran  = $this->withLock($this->name, function () use ($date, $time): void {
            $n = 0;
            foreach ($this->sites() as $user) {
                $n += (new TaskService($user))->markMissed($date, $time);
            }
            CLI::write("{$n} tugas ditandai terlewat.");
        });
        if (! $ran) {
            CLI::write("{$this->name} sedang berjalan di proses lain; dilewati.");
        }
    }
}
