<?php

namespace App\Modules\Synchronization;

use App\Modules\Capture\CaptureRequest;
use App\Modules\Capture\CaptureService;
use App\Modules\Identity\User;
use App\Modules\Tasks\TaskRequest;
use App\Modules\Tasks\TaskService;
use App\Shared\ApiController;
use App\Shared\VersionConflict;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class SyncController extends ApiController
{
    /** Applies queued offline operations one by one. One bad entry never blocks the others. */
    public function store(Request $request, Idempotency $idempotency, CaptureService $captures, TaskService $tasks)
    {
        $data = $request->validate([
            'operations' => ['required', 'array', 'min:1', 'max:50'],
            'operations.*.key' => ['required', 'uuid', 'distinct'],
            'operations.*.type' => ['required', Rule::in(['capture.create', 'task.update'])],
            'operations.*.payload' => ['required', 'array'],
        ]);
        $user = $this->user();
        $results = [];
        $waiting = []; // tasks whose earlier edit must be retried first
        foreach ($data['operations'] as $op) {
            try {
                if (isset($waiting[$op['payload']['id'] ?? ''])) {
                    $results[] = ['key' => $op['key'], 'status' => 'failed', 'retryable' => true, 'error' => 'Menunggu perubahan sebelumnya.'];

                    continue;
                }
                $payload = Validator::validate($op['payload'], $this->rules($op['type'], $user));
                $run = $idempotency->run($user, $op['key'], $op['type'], $payload,
                    fn () => ['id' => ($op['type'] === 'task.update' ? $tasks->merge($user, $payload) : $captures->create($user, $payload))->id]);
                $results[] = ['key' => $op['key'], 'status' => $run['duplicate'] ? 'duplicate' : 'done', 'id' => $run['result']['id']];
            } catch (VersionConflict $e) {
                $results[] = ['key' => $op['key'], 'status' => 'conflict', 'error' => $e->getMessage(), 'current' => $e->current];
            } catch (ValidationException|IdempotencyMismatch $e) {
                $results[] = ['key' => $op['key'], 'status' => 'failed', 'retryable' => false, 'error' => $e->getMessage()];
            } catch (Throwable $e) {
                report($e);
                if ($op['type'] === 'task.update') {
                    $waiting[$op['payload']['id']] = true;
                }
                $results[] = ['key' => $op['key'], 'status' => 'failed', 'retryable' => true, 'error' => 'Gagal menyimpan di server.'];
            }
        }

        return $this->ok($results);
    }

    private function rules(string $type, User $user): array
    {
        if ($type === 'capture.create') {
            return CaptureRequest::rulesFor($user);
        }
        $fields = collect(TaskRequest::rulesFor($user, partial: true))->except('version');

        return [
            'id' => ['required', 'uuid'], 'changed_at' => ['required', 'date'],
            'changes' => ['required', 'array:'.$fields->keys()->implode(',')], 'base' => ['present', 'array'],
        ] + $fields->mapWithKeys(fn ($rules, $field) => ["changes.$field" => $rules, "base.$field" => ['nullable']])->all();
    }
}
