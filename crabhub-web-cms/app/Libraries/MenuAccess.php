<?php

namespace App\Libraries;

/**
 * Hak akses menu web per peran (PRD §3: responsibility CRAB_OWNER / CRAB_MANAGER / CRAB_WORKER, flag R/I/E/D per menu).
 * Dipakai MenuAccessFilter (server) dan layout (sidebar/tab), sehingga UI dan server selalu sama.
 *
 * shortcut: hak dibaca dari app/Data/stub/page-peran.json (data contoh halaman Peran & akses);
 * ganti dengan query fnd_resp_groups + fnd_resp_role saat backend ada.
 */
class MenuAccess
{
    /** Peran sesi web => responsibility. */
    private const RESPONSIBILITY = [
        'owner'   => 'CRAB_OWNER',
        'manager' => 'CRAB_MANAGER',
        'worker'  => 'CRAB_WORKER',
    ];

    /** Id halaman (data-page / segmen /crab/ajax/<id>) => id menu fnd_menu. */
    private const PAGE_MENU = [
        'beranda'      => 'beranda',
        'budidaya'     => 'budidaya.batch',
        'rak'          => 'budidaya.rak',
        'pakan'        => 'pakan.stok',
        'penyesuaian'  => 'pakan.penyesuaian',
        'analitik'     => 'analitik',
        'catatan'      => 'catatan.tinjau',
        'input-manual' => 'catatan.manual',
        'profil'       => 'profil.pengaturan',
        'peran'        => 'profil.akun',
    ];

    /** URL sub-halaman => id halaman; halaman menu utama memakai URL = id. */
    private const URI_PAGE = [
        'budidaya/rak'         => 'rak',
        'pakan/penyesuaian'    => 'penyesuaian',
        'catatan/input-manual' => 'input-manual',
        'profil/peran'         => 'peran',
    ];

    private static ?array $rights = null;

    /** Hak menu untuk peran: ['beranda' => 'RIED', ...]; kosong bila peran tidak dikenal. */
    public static function rights(?string $role): array
    {
        if (self::$rights === null) {
            $data         = json_decode(file_get_contents(APPPATH . 'Data/stub/page-peran.json'), true);
            self::$rights = array_column($data['responsibilities'], 'rights', 'id');
        }

        return self::$rights[self::RESPONSIBILITY[$role] ?? ''] ?? [];
    }

    /** Boleh $flag (R/I/E/D) pada halaman $page? Halaman tanpa menu (shell, pencarian) cukup login. */
    public static function canPage(?string $role, string $page, string $flag = 'R'): bool
    {
        $menu = self::PAGE_MENU[$page] ?? null;
        if ($menu === null) {
            return self::rights($role) !== [];
        }

        return str_contains(self::rights($role)[$menu] ?? '', $flag);
    }

    /** Id halaman untuk path request ('budidaya/rak', 'crab/ajax/rak', 'analitik'); null bila bukan halaman menu. */
    public static function pageForPath(string $path): ?string
    {
        $path = trim($path, '/');
        if (str_starts_with($path, 'crab/ajax/')) {
            $path = substr($path, strlen('crab/ajax/'));
        }
        $page = self::URI_PAGE[$path] ?? $path;

        return isset(self::PAGE_MENU[$page]) ? $page : null;
    }
}
