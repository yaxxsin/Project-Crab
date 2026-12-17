<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * GET /health untuk healthcheck container (LLD §12): publik, tanpa sesi, cek DB + folder writable.
 *
 * @internal
 */
final class HealthTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testHealthIsPublicAndOk(): void
    {
        $result = $this->get('/health');

        $result->assertStatus(200);
        $result->assertJSONExact(['status' => 'ok', 'db' => true, 'writable' => true]);
    }
}
