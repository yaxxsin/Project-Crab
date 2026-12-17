<?php

namespace App\Libraries;

use App\Services\UserAuth;

/**
 * Hak akses menu web per peran (PRD §3: responsibility CRAB_OWNER / CRAB_MANAGER / CRAB_WORKER, flag R/I/E/D per menu),
 * dibaca dari fnd_resp_role. Dipakai MenuAccessFilter (server) dan layout (sidebar/tab), sehingga UI dan server selalu sama.
 */
class MenuAccess
{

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
        'qr'           => 'budidaya.qr', // GET /crab/ajax/qr: label QR (F-13)
    ];

    /** URL sub-halaman => id halaman; halaman menu utama memakai URL = id. */
    private const URI_PAGE = [
        'budidaya/rak'         => 'rak',
        'pakan/penyesuaian'    => 'penyesuaian',
        'catatan/input-manual' => 'input-manual',
        'profil/peran'         => 'peran',
    ];

    /** @var array<string, array<string, string>> per responsibility, sekali per request */
    private static array $rights = [];

    /** Hak menu untuk peran: ['beranda' => 'RIED', ...]; kosong bila peran tidak dikenal. Menu tanpa flag tidak ikut. */
    public static function rights(?string $role): array
    {
        $resp = array_search($role, UserAuth::ROLE, true);
        if ($resp === false) {
            return [];
        }

        return self::$rights[$resp] ??= array_column(db_connect()->query(
            "SELECT r.menu_id || CASE WHEN r.sub_menu_id = '' THEN '' ELSE '.' || r.sub_menu_id END AS id,
                    CASE WHEN r.flag_read THEN 'R' ELSE '' END || CASE WHEN r.flag_insert THEN 'I' ELSE '' END
                 || CASE WHEN r.flag_edit THEN 'E' ELSE '' END || CASE WHEN r.flag_delete THEN 'D' ELSE '' END AS flags
             FROM fnd_resp_role r JOIN fnd_menu m USING (app_id, menu_id, sub_menu_id)
             WHERE r.responsibility_id = ? AND r.app_id = 'CRAB' AND m.enabled_flag
               AND (r.flag_read OR r.flag_insert OR r.flag_edit OR r.flag_delete)
             ORDER BY m.sort_order",
            [$resp],
        )->getResultArray(), 'flags', 'id');
    }

    /** Lupakan hak yang sudah dibaca (setelah matriks diubah, dan antar-tes). */
    public static function forget(): void
    {
        self::$rights = [];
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

    /** Id halaman untuk path request ('budidaya/rak', 'crab/ajax/rak', 'crab/ajax/rak/A/box', 'analitik'); null bila bukan halaman menu. */
    public static function pageForPath(string $path): ?string
    {
        $path = trim($path, '/');
        if (str_starts_with($path, 'crab/ajax/')) {
            $path = explode('/', substr($path, strlen('crab/ajax/')))[0]; // aksi crab/ajax/<halaman>/... ikut hak halamannya
        }
        $page = self::URI_PAGE[$path] ?? $path;

        return isset(self::PAGE_MENU[$page]) ? $page : null;
    }
}
