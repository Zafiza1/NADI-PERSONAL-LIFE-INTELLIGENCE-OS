<?php

namespace App\Shared;

use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/** The record changed on another device since the client loaded it. The user decides which version wins. */
final class VersionConflict extends RuntimeException
{
    public function __construct(public readonly Model $current)
    {
        parent::__construct('Data ini sudah berubah di perangkat lain.');
    }

    public static function check(Model $current, ?int $clientVersion): void
    {
        if ($clientVersion !== null && $clientVersion !== $current->version) {
            throw new self($current);
        }
    }
}
