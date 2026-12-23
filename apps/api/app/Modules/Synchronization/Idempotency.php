<?php

namespace App\Modules\Synchronization;

use App\Modules\Identity\User;
use Closure;
use Illuminate\Support\Facades\DB;

/** Runs an operation at most once per key. A repeat returns the first result instead of a second record. */
final class Idempotency
{
    /**
     * @param  Closure(): array  $operation
     * @return array{result: array, duplicate: bool}
     */
    public function run(User $user, string $key, string $type, array $payload, Closure $operation): array
    {
        $hash = hash('sha256', $type.json_encode($payload));

        return DB::transaction(function () use ($user, $key, $type, $hash, $operation) {
            // Serialises concurrent requests carrying the same key until commit.
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["$user->id:$key"]);
            if ($seen = SyncOperation::ownedBy($user)->where('idempotency_key', $key)->first()) {
                if ($seen->payload_hash !== $hash) {
                    throw new IdempotencyMismatch;
                }

                return ['result' => $seen->result, 'duplicate' => true];
            }
            $result = $operation();
            SyncOperation::createFor($user, ['idempotency_key' => $key, 'type' => $type, 'payload_hash' => $hash, 'result' => $result]);

            return ['result' => $result, 'duplicate' => false];
        });
    }
}
