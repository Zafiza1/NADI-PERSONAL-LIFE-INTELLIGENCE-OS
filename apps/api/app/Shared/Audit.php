<?php

namespace App\Shared;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Audit
{
    public static function log(?string $userId, string $action, ?string $entityType = null, ?string $entityId = null, array $meta = []): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid7(), 'user_id' => $userId, 'action' => $action,
            'entity_type' => $entityType, 'entity_id' => $entityId,
            'meta' => $meta ? json_encode($meta) : null, 'ip_address' => request()->ip(),
        ]);
    }
}
