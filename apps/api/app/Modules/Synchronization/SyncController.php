<?php

namespace App\Modules\Synchronization;

use App\Modules\Capture\CaptureRequest;
use App\Modules\Capture\CaptureService;
use App\Shared\ApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class SyncController extends ApiController
{
    /** Applies queued offline operations one by one. One bad entry never blocks the others. */
    public function store(Request $request, Idempotency $idempotency, CaptureService $captures)
    {
        $data = $request->validate([
            'operations' => ['required', 'array', 'min:1', 'max:50'],
            'operations.*.key' => ['required', 'uuid', 'distinct'],
            'operations.*.type' => ['required', Rule::in(['capture.create'])],
            'operations.*.payload' => ['required', 'array'],
        ]);
        $user = $this->user();
        $results = [];
        foreach ($data['operations'] as $op) {
            try {
                $payload = Validator::validate($op['payload'], CaptureRequest::rulesFor($user));
                $run = $idempotency->run($user, $op['key'], $op['type'], $payload,
                    fn () => ['id' => $captures->create($user, $payload)->id]);
                $results[] = ['key' => $op['key'], 'status' => $run['duplicate'] ? 'duplicate' : 'done', 'id' => $run['result']['id']];
            } catch (ValidationException|IdempotencyMismatch $e) {
                $results[] = ['key' => $op['key'], 'status' => 'failed', 'retryable' => false, 'error' => $e->getMessage()];
            } catch (Throwable $e) {
                report($e);
                $results[] = ['key' => $op['key'], 'status' => 'failed', 'retryable' => true, 'error' => 'Gagal menyimpan di server.'];
            }
        }

        return $this->ok($results);
    }
}
