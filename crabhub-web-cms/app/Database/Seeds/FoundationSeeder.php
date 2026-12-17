<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Data referensi untuk semua lingkungan (juga produksi): menu fnd_menu, responsibility, matriks hak fnd_resp_role
 * (PRD §2/§5), dan satuan. Aman dijalankan berulang: baris yang sudah ada (termasuk hak yang diubah owner) tidak ditimpa.
 */
class FoundationSeeder extends Seeder
{
    /** Id UI => [label, WEB|MOB]. Id 'induk.sub' disimpan sebagai menu_id 'induk' + sub_menu_id 'sub'. */
    public const MENUS = [
        'beranda'           => ['Beranda', 'WEB'],
        'budidaya'          => ['Budidaya', 'WEB'],
        'budidaya.batch'    => ['Batch & apartemen', 'WEB'],
        'budidaya.rak'      => ['Rak & box', 'WEB'],
        'budidaya.qr'       => ['Cetak QR', 'WEB'],
        'pakan'             => ['Pakan', 'WEB'],
        'pakan.stok'        => ['Stok & pembelian', 'WEB'],
        'pakan.penyesuaian' => ['Penyesuaian stok', 'WEB'],
        'analitik'          => ['Analitik keuangan', 'WEB'],
        'catatan'           => ['Catatan', 'WEB'],
        'catatan.tinjau'    => ['Tinjau sinkron', 'WEB'],
        'catatan.foto'      => ['Foto bukti', 'WEB'],
        'catatan.manual'    => ['Input manual', 'WEB'],
        'profil'            => ['Profil', 'WEB'],
        'profil.pengaturan' => ['Tambak & pengaturan', 'WEB'],
        'profil.akun'       => ['Peran & kelola akun', 'WEB'],
        'm.tugas'           => ['Tugas', 'MOB'],
        'm.tebar'           => ['Tebar', 'MOB'],
        'm.pakan'           => ['Pakan', 'MOB'],
        'm.air'             => ['Cek air', 'MOB'],
        'm.mortalitas'      => ['Mortalitas', 'MOB'],
        'm.panen'           => ['Panen', 'MOB'],
        'm.karantina'       => ['Karantina', 'MOB'],
    ];

    public const RESPONSIBILITIES = [
        'CRAB_OWNER'   => ['Owner', 'Akses penuh web dan mobile, termasuk analitik keuangan dan kelola akun.'],
        'CRAB_MANAGER' => ['Manajer', 'Sama dengan owner, tanpa analitik keuangan dan kelola akun.'],
        'CRAB_WORKER'  => ['Pekerja lapangan', 'Hanya aplikasi mobile: tugas harian, tebar, pakan, cek air, mortalitas, panen.'],
    ];

    /** Hak bawaan: owner semua menu RIED; manajer tanpa analitik & profil.akun; pekerja hanya menu mobile. */
    public static function defaultRights(): array
    {
        $all = array_fill_keys(array_keys(self::MENUS), 'RIED');

        return [
            'CRAB_OWNER'   => $all,
            'CRAB_MANAGER' => array_diff_key($all, ['analitik' => 1, 'profil.akun' => 1]),
            'CRAB_WORKER'  => ['m.tugas' => 'RE', 'm.tebar' => 'RI', 'm.pakan' => 'RI', 'm.air' => 'RI', 'm.mortalitas' => 'RI', 'm.panen' => 'RI', 'm.karantina' => 'RI'],
        ];
    }

    /** 'budidaya.batch' => ['budidaya', 'batch']; 'beranda' => ['beranda', '']. */
    public static function splitMenuId(string $id): array
    {
        return array_pad(explode('.', $id, 2), 2, '');
    }

    public function run(): void
    {
        $menus = [];
        $order = 0;
        foreach (self::MENUS as $id => [$label, $type]) {
            [$menu, $sub] = self::splitMenuId($id);
            $menus[]      = ['app_id' => 'CRAB', 'menu_id' => $menu, 'sub_menu_id' => $sub, 'menu_label' => $label, 'form_type' => $type, 'sort_order' => $order += 10];
        }
        $this->db->table('fnd_menu')->ignore(true)->insertBatch($menus);

        $resp = [];
        foreach (self::RESPONSIBILITIES as $id => [$name, $desc]) {
            $resp[] = ['responsibility_id' => $id, 'responsibility_name' => $name, 'description' => $desc];
        }
        $this->db->table('fnd_responsibility')->ignore(true)->insertBatch($resp);

        $roles = [];
        foreach (self::defaultRights() as $respId => $rights) {
            foreach ($rights as $id => $flags) {
                [$menu, $sub] = self::splitMenuId($id);
                $roles[]      = [
                    'responsibility_id' => $respId, 'app_id' => 'CRAB', 'menu_id' => $menu, 'sub_menu_id' => $sub,
                    'flag_read'         => str_contains($flags, 'R'), 'flag_insert' => str_contains($flags, 'I'),
                    'flag_edit'         => str_contains($flags, 'E'), 'flag_delete' => str_contains($flags, 'D'),
                ];
            }
        }
        $this->db->table('fnd_resp_role')->ignore(true)->insertBatch($roles);

        $this->db->table('mtl_uom_classes')->ignore(true)->insertBatch([
            ['uom_class' => 'WEIGHT', 'description' => 'Berat'],
            ['uom_class' => 'QTY', 'description' => 'Jumlah'],
        ]);
        $this->db->table('mtl_units_of_measure')->ignore(true)->insertBatch([
            ['uom_code' => 'KG', 'uom_class' => 'WEIGHT', 'unit_of_measure' => 'Kilogram', 'base_uom_flag' => true, 'conversion_rate' => 1],
            ['uom_code' => 'SAK', 'uom_class' => 'WEIGHT', 'unit_of_measure' => 'Sak (25 kg)', 'base_uom_flag' => false, 'conversion_rate' => 25],
            ['uom_code' => 'EKOR', 'uom_class' => 'QTY', 'unit_of_measure' => 'Ekor', 'base_uom_flag' => true, 'conversion_rate' => 1],
        ]);
        // Versi minimum aplikasi lapangan (LLD §5.4); naikkan min_build_number saat build lama harus diperbarui.
        $this->db->table('fnd_mobile_app_versions')->ignore(true)->insert(['platform' => 'ANDROID', 'min_build_number' => 1, 'latest_build_number' => 1]);
    }
}
