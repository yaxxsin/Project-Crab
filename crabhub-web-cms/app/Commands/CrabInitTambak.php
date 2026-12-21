<?php

declare(strict_types=1);

namespace App\Commands;

use App\Database\Seeds\DevSeeder;
use App\Services\UserAuth;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

/**
 * Deploy pertama: perusahaan, tambak, gudang, item bibit, SOP bawaan, dan akun owner pertama.
 * Hanya jalan di database tanpa perusahaan. Kata sandi owner dibuat acak dan dicetak sekali.
 */
class CrabInitTambak extends BaseCommand
{
    protected $group       = 'Crab';
    protected $name        = 'crab:init-tambak';
    protected $description = 'Buat tambak dan akun owner pertama (sekali, saat deploy pertama).';
    protected $usage       = 'crab:init-tambak --company "PT Nama" --site "Nama Tambak" --location "Kota" --owner "Nama Owner" --email owner@domain';

    public function run(array $params)
    {
        $opt = [];
        foreach (['company', 'site', 'location', 'owner', 'email'] as $k) {
            $opt[$k] = trim((string) ($params[$k] ?? CLI::getOption($k) ?? ''));
            if ($opt[$k] === '') {
                CLI::error("--{$k} wajib diisi. Pemakaian: php spark {$this->usage}");

                return EXIT_ERROR;
            }
        }
        if (! filter_var($opt['email'], FILTER_VALIDATE_EMAIL)) {
            CLI::error('--email tidak valid.');

            return EXIT_ERROR;
        }

        $db = Database::connect();
        if ($db->table('hr_organizations')->countAllResults() > 0) {
            CLI::error('Sudah ada perusahaan di database; perintah ini hanya untuk deploy pertama. Tambah akun lewat Peran & akses.');

            return EXIT_ERROR;
        }

        $code    = static fn (string $s, int $len): string => substr(preg_replace('/[^A-Z0-9]/', '', strtoupper($s)) ?: 'TAMBAK', 0, $len);
        $company = $code($opt['company'], 10);
        $site    = $code($opt['site'], 20);
        $wh      = $site . '-GUDANG';
        $user    = $code(explode(' ', $opt['owner'])[0], 20);
        $pass    = bin2hex(random_bytes(8)); // 16 karakter, di atas minimum 10 (LLD §8)
        $by      = ['created_by' => $user];
        $tenant  = ['company_id' => $company, 'site_id' => $site, 'created_by' => $user, 'last_updated_by' => $user];

        $db->transException(true)->transStart();
        $db->table('hr_organizations')->insert(['company_id' => $company, 'company_name' => $opt['company']] + $by);
        $db->table('hr_organization_units')->insert($tenant + ['site_name' => $opt['site'], 'owner_name' => $opt['owner'], 'location' => $opt['location']]);
        $db->table('hr_organization_io')->insert($tenant + ['warehouse_id' => $wh, 'warehouse_name' => 'Gudang pakan ' . $opt['site']]);
        $db->table('fnd_user')->insert(['user_id' => $user, 'user_name' => $opt['owner'], 'email_address' => $opt['email'], 'user_password' => UserAuth::hash($pass)] + $by);
        $db->table('fnd_resp_groups')->insert(['user_id' => $user, 'responsibility_id' => 'CRAB_OWNER'] + $by);
        $db->table('fnd_user_org')->insert(['user_id' => $user, 'company_id' => $company, 'site_id' => $site] + $by);
        $db->table('fnd_user_io')->insert(['user_id' => $user, 'company_id' => $company, 'warehouse_id' => $wh] + $by);
        $db->table('mtl_items_all')->insert([
            'company_id' => $company, 'item_code' => 'BIBIT', 'item_name' => 'Bibit kepiting bakau', 'item_category' => 'SEED', 'primary_uom_code' => 'EKOR',
        ] + $by);
        foreach (DevSeeder::TASK_TEMPLATES as [$tpl, $title, $cat, $freq, $time, $photo, $scope, $list]) {
            $db->table('crab_task_templates')->insert($tenant + [
                'template_code' => $tpl, 'title' => $title, 'category' => $cat, 'frequency' => $freq, 'due_time' => $time,
                'requires_photo' => $photo, 'subtask_scope' => $scope, 'checklist_items' => $list === null ? null : json_encode($list),
            ]);
        }
        $db->transComplete();

        CLI::write("Tambak {$opt['site']} ({$company}/{$site}) dibuat.", 'green');
        CLI::write("Login owner: {$opt['email']}");
        CLI::write("Kata sandi : {$pass}", 'yellow');
        CLI::write('Simpan kata sandi ini sekarang; tidak ditampilkan lagi.');

        return EXIT_SUCCESS;
    }
}
