<?php

namespace App\Modules\Capture;

use App\AI\CaptureInterpreter;
use App\Modules\Identity\User;
use App\Modules\Intelligence\Proposal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class CaptureService
{
    public function __construct(private RuleClassifier $rules, private CaptureInterpreter $ai) {}

    /** Stores the raw text, then proposes a structured record. Nothing reaches another module without approval. */
    public function create(User $user, array $data): Capture
    {
        return DB::transaction(function () use ($user, $data) {
            // Eloquent drops the offset of an ISO string, so convert to UTC first.
            $at = CarbonImmutable::parse($data['captured_at'] ?? 'now', $user->settings->timezone)->utc();
            $capture = Capture::createFor($user, ['captured_at' => $at] + $data);
            $this->propose($capture, [$this->rules->classify($user, $capture->content)], 'rules');

            return $capture->load('proposals');
        });
    }

    /** Replaces undecided proposals with the AI's reading of the same text. */
    public function interpret(Capture $capture): Capture
    {
        $items = $this->ai->interpret($capture->user, $capture->content); // outside the transaction: may take a while

        return DB::transaction(function () use ($capture, $items) {
            $capture->proposals()->where('status', 'pending')->delete();
            $this->propose($capture, $items, 'ai');

            return $capture->load('proposals');
        });
    }

    private function propose(Capture $capture, array $items, string $origin): void
    {
        foreach ($items as $item) {
            Proposal::createFor($capture->user, $item + ['capture_id' => $capture->id, 'origin' => $origin]);
        }
        $capture->update(['status' => 'proposed']);
    }

    public function dismiss(Capture $capture): void
    {
        DB::transaction(function () use ($capture) {
            $capture->proposals()->where('status', 'pending')->update(['status' => 'rejected', 'decided_at' => now()]);
            $capture->update(['status' => 'dismissed']);
        });
    }
}
