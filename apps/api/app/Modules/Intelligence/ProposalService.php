<?php

namespace App\Modules\Intelligence;

use App\Modules\Finance\FinanceService;
use App\Modules\Finance\TransactionRequest;
use App\Modules\Identity\User;
use App\Modules\Memory\MemoryRequest;
use App\Modules\Memory\MemoryService;
use App\Modules\Projects\ProjectRequest;
use App\Modules\Projects\ProjectService;
use App\Modules\Tasks\TaskRequest;
use App\Modules\Tasks\TaskService;
use App\Shared\Audit;
use App\Shared\OwnedModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * The only path from a suggestion to a stored record. It runs when the signed-in user approves,
 * with the same validation and services as the regular forms. Nothing in app/AI calls approve().
 */
final class ProposalService
{
    public const ACTIONS = [
        'create_task' => TaskRequest::class, 'create_transaction' => TransactionRequest::class,
        'create_memory' => MemoryRequest::class, 'create_project' => ProjectRequest::class,
    ];

    public function __construct(
        private TaskService $tasks, private FinanceService $finance,
        private MemoryService $memories, private ProjectService $projects,
    ) {}

    public function approve(Proposal $proposal, ?array $edited): Proposal
    {
        return DB::transaction(function () use ($proposal, $edited) {
            $proposal = Proposal::whereKey($proposal->id)->lockForUpdate()->firstOrFail();
            abort_if($proposal->status !== 'pending', 409, 'Usulan ini sudah diputuskan.');
            $payload = $edited ?? $proposal->payload;
            $record = $this->execute($proposal->user, $proposal->action, $payload);
            $proposal->update(['status' => 'approved', 'payload' => $payload, 'result_id' => $record->id, 'decided_at' => now()]);
            $this->closeCapture($proposal);
            Audit::log($proposal->user_id, 'proposal.approved', $proposal->action, $record->id, ['origin' => $proposal->origin, 'edited' => $edited !== null]);

            return $proposal;
        });
    }

    public function reject(Proposal $proposal): Proposal
    {
        return DB::transaction(function () use ($proposal) {
            $proposal = Proposal::whereKey($proposal->id)->lockForUpdate()->firstOrFail();
            abort_if($proposal->status !== 'pending', 409, 'Usulan ini sudah diputuskan.');
            $proposal->update(['status' => 'rejected', 'decided_at' => now()]);
            $this->closeCapture($proposal);

            return $proposal;
        });
    }

    private function execute(User $user, string $action, array $payload): OwnedModel
    {
        $data = Validator::validate($payload, self::ACTIONS[$action]::rulesFor($user));

        return match ($action) {
            'create_task' => $this->tasks->create($user, $data),
            'create_transaction' => $this->finance->save($user, null, $data),
            'create_memory' => $this->memories->create($user, $data),
            'create_project' => $this->projects->create($user, $data),
        };
    }

    private function closeCapture(Proposal $proposal): void
    {
        $capture = $proposal->capture;
        if (! $capture || $capture->proposals()->where('status', 'pending')->exists()) {
            return;
        }
        $capture->update(['status' => $capture->proposals()->where('status', 'approved')->exists() ? 'processed' : 'dismissed']);
    }
}
