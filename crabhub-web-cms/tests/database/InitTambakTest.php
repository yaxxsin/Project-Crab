<?php

use App\Database\Seeds\FoundationSeeder;
use App\Services\UserAuth;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\StreamFilterTrait;

/**
 * crab:init-tambak: deploy pertama membuat tambak + owner yang bisa login; kali kedua ditolak.
 *
 * @internal
 */
final class InitTambakTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use StreamFilterTrait;

    protected $refresh   = true;
    protected $namespace = null;
    protected $seed      = FoundationSeeder::class;

    private const ARGS = 'crab:init-tambak --company "PT Uji Coba" --site "Tambak Uji" --location Tarakan --owner "Budi Santoso" --email budi@uji.id';

    public function testCreatesTambakAndLoginableOwner(): void
    {
        command(self::ARGS);
        preg_match('/Kata sandi : (\w+)/', $this->getStreamFilterBuffer(), $m);
        $this->assertNotEmpty($m[1] ?? null, 'kata sandi dicetak');

        $this->seeInDatabase('hr_organization_units', ['company_id' => 'PTUJICOBA', 'site_id' => 'TAMBAKUJI']);
        $this->seeInDatabase('fnd_resp_groups', ['user_id' => 'BUDI', 'responsibility_id' => 'CRAB_OWNER']);
        $this->assertSame(7, $this->db->table('crab_task_templates')->where('site_id', 'TAMBAKUJI')->countAllResults());

        $user = (new UserAuth())->attempt('budi@uji.id', $m[1]);
        $this->assertSame('owner', $user['role']);
    }

    public function testRefusesSecondRun(): void
    {
        command(self::ARGS);
        $this->resetStreamFilterBuffer();
        command(str_replace('budi@uji.id', 'lain@uji.id', self::ARGS));

        $this->assertStringContainsString('hanya untuk deploy pertama', $this->getStreamFilterBuffer());
        $this->dontSeeInDatabase('fnd_user', ['email_address' => 'lain@uji.id']);
    }
}
