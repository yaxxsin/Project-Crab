<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/** Pengaturan CrabHub; bisa ditimpa dari .env, mis. crab.evidenceMaxBytes = 2097152. */
class Crab extends BaseConfig
{
    /** Batas foto bukti setelah kompresi di HP (PRD §10.3). */
    public int $evidenceMaxBytes = 2097152;

    /** Driver arsip foto: 'log' (uji, tidak ke Google Drive). Driver GDrive asli butuh kredensial (lihat docs/api/mobile-api.md). */
    public string $archiveDriver = 'log';

    /** Driver push: 'log' (uji, tidak ke FCM). Driver FCM asli butuh service account (lihat docs/api/mobile-api.md). */
    public string $pushDriver = 'log';
}
