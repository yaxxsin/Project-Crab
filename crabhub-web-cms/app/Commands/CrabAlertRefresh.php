<?php

declare(strict_types=1);

namespace App\Commands;

use App\Commands\Concerns\AdvisoryLock;
use App\Services\Crab\NotificationService;
use App\Services\Push\LogPushDriver;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** Penjadwal periodik (LLD §7): Peringatan stok pakan batch menipis, lalu kirim push. */
class CrabAlertRefresh extends BaseCommand
{
    use AdvisoryLock;

    protected $group       = 'Crab';
    protected $name        = 'crab:alert-refresh';
    protected $description = 'Peringatan stok pakan batch menipis, lalu kirim push.';
    protected $usage       = 'crab:alert-refresh [--date Y-m-d]';

    public function run(array $params)
    {
        $date = $this->dateOption($params);
        $time = (string) (($params['time'] ?? CLI::getOption('time')) ?? date('H:i'));
        if ($date === null || ! preg_match('/^([01]\\d|2[0-3]):[0-5]\\d$/', $time)) {
            CLI::error('--date Y-m-d, --time H:i.');

            return EXIT_ERROR;
        }
        $ran = $this->withLock($this->name, function () use ($date, $time): void {
            [$n, $sent] = [0, 0];
            $driver     = LogPushDriver::fromConfig();
            foreach ($this->sites() as $user) {
                $svc = new NotificationService($user);
                $n += $svc->alertLowVirtualStock($date);
                $sent += $svc->sendPending($driver);
            }
            CLI::write("{$n} item stok menipis, {$sent} push terkirim.");
        });
        if (! $ran) {
            CLI::write("{$this->name} sedang berjalan di proses lain; dilewati.");
        }
    }
}
