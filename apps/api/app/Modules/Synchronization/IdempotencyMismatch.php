<?php

namespace App\Modules\Synchronization;

use RuntimeException;

final class IdempotencyMismatch extends RuntimeException
{
    protected $message = 'Kunci idempotensi ini sudah dipakai untuk data yang berbeda.';
}
