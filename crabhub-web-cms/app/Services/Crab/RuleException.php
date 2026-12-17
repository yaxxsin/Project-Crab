<?php

namespace App\Services\Crab;

use DomainException;

/** Aturan bisnis yang menolak aksi: kode bisnis + pesan untuk pengguna + status HTTP (format respons LLD §5.1). */
final class RuleException extends DomainException
{
    /** @param array<string, string> $errors pesan per field (validasi) */
    public function __construct(public readonly string $errorCode, string $message, public readonly int $status = 409, public readonly array $errors = [])
    {
        parent::__construct($message);
    }
}
