<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\ApiToken;

/**
 * Helper tes API mobile: token dari ApiToken langsung (tanpa login), header bawaan perangkat, respons JSON terurai.
 * Dipakai bersama DatabaseTestTrait + FeatureTestTrait.
 */
trait ApiTestTrait
{
    protected function token(string $user = 'RUDI', string $device = 'TEST-DEVICE'): string
    {
        return (new ApiToken($this->db))->issue($user, $device);
    }

    /**
     * @param array<string, string> $headers menimpa header bawaan (mis. Authorization, X-App-Build, X-Device-Time)
     *
     * @return array{0: int, 1: array<string, mixed>} [status HTTP, body JSON]
     */
    protected function api(string $method, string $path, array $body = [], ?string $user = 'RUDI', array $headers = []): array
    {
        $headers += [
            'X-Device-Id'   => 'TEST-DEVICE',
            'X-App-Build'   => '1',
            'X-Device-Time' => date('Y-m-d H:i:s'),
        ];
        if ($user !== null && ! isset($headers['Authorization'])) {
            $headers['Authorization'] = 'Bearer ' . $this->token($user, $headers['X-Device-Id']);
        }
        $result = $this->withHeaders($headers)->withBodyFormat('json')->call($method, '/api/mobile/crab/' . ltrim($path, '/'), $body);

        return [$result->response()->getStatusCode(), json_decode($result->getJSON() ?: '[]', true) ?? []];
    }
}
