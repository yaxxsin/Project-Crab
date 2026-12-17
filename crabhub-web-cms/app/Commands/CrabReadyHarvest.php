<?php

declare(strict_types=1);

namespace App\Commands;

use App\Commands\Concerns\AdvisoryLock;
use App\Services\Crab\TaskService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** Penjadwal 00:10: siklus GROWING yang mencapai expected_harvest_date → READY_HARVEST. */
class CrabReadyHarvest extends BaseCommand
{
    use AdvisoryLock;

    protected $group       = 'Crab';
    protected $name        = 'crab:ready-harvest';
    protected $description = 'Tandai siklus mencapai masa panen sebagai READY_HARVEST.';
    protected $usage       = 'crab:ready-harvest [--date Y-m-d]';

    public function run(array $params)
    {
        $date = $this->dateOption($params);
        if ($date === null) {
            CLI::error('--date harus berformat Y-m-d.');

            return EXIT_ERROR;
        }
        $ran  = $this->withLock($this->name, function () use ($date): void {
            $n = 0;
            foreach ($this->sites() as $user) {
                $n += (new TaskService($user))->readyHarvest($date);
            }
            CLI::write("{$n} kepiting siap panen.");
        });
        if (! $ran) {
            CLI::write("{$this->name} sedang berjalan di proses lain; dilewati.");
        }
    }
}
