<?php

declare(strict_types=1);

namespace App\Commands;

use App\Commands\Concerns\AdvisoryLock;
use App\Services\Crab\NotificationService;
use App\Services\Push\LogPushDriver;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** Penjadwal periodik (LLD §7): Kirim pengingat tugas yang lewat jam + 30 menit. */
class CrabTaskReminder extends BaseCommand
{
    use AdvisoryLock;

    protected $group       = 'Crab';
    protected $name        = 'crab:task-reminder';
    protected $description = 'Kirim pengingat tugas yang lewat jam + 30 menit.';
    protected $usage       = 'crab:task-reminder [--date Y-m-d] [--time H:i]';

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
                $n += $svc->remindTasks($date, $time);
                $sent += $svc->sendPending($driver);
            }
            CLI::write("{$n} pengingat dibuat, {$sent} push terkirim.");
        });
        if (! $ran) {
            CLI::write("{$this->name} sedang berjalan di proses lain; dilewati.");
        }
    }
}
