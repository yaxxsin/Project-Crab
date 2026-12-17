<?php

declare(strict_types=1);

namespace App\Services\Push;

/** Pengirim push ke HP (FCM di produksi). */
interface PushDriver
{
    /** @return bool false = gagal kirim (notifikasi ditandai FAILED) */
    public function send(string $fcmToken, string $title, string $body, array $data): bool;
}
