<?php

declare(strict_types=1);

namespace App\Services\Crab\Sync;

use RuntimeException;

/** Rujukan entri offline lain (cycle_client_ref, source_client_ref) belum ada di server: kirim ulang nanti (LLD §6.3). */
final class RetryLater extends RuntimeException
{
}
