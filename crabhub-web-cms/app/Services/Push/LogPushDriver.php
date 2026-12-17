<?php

declare(strict_types=1);

namespace App\Services\Push;

/** Driver uji: tidak menghubungi FCM; hanya mencatat ke log. */
final class LogPushDriver implements PushDriver
{
    public function send(string $fcmToken, string $title, string $body, array $data): bool
    {
        log_message('info', 'push(log) {title} → token …{tail}', ['title' => $title, 'tail' => substr($fcmToken, -6)]);

        return true;
    }

    /** Driver dari config Crab::pushDriver. */
    public static function fromConfig(): PushDriver
    {
        return match (config('Crab')->pushDriver) {
            'log'   => new self(),
            default => throw new \RuntimeException('crab.pushDriver tidak dikenal: ' . config('Crab')->pushDriver),
        };
    }
}
