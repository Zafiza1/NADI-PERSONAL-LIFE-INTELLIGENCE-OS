<?php

namespace App\Modules\Finance;

use App\Modules\Identity\User;
use App\Shared\Recurrence;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class RecurringService
{
    private const COPIED = ['type', 'account_id', 'to_account_id', 'category_id', 'goal_id', 'amount_minor', 'description'];

    public function __construct(private FinanceService $finance) {}

    public function query(User $user): Builder
    {
        return RecurringTransaction::ownedBy($user)->with(Transaction::WITH)->orderBy('next_date')->orderBy('id');
    }

    public function save(User $user, ?RecurringTransaction $plan, array $data): RecurringTransaction
    {
        $plan ??= tap(new RecurringTransaction, fn ($p) => $p->user_id = $user->id);
        $plan->fill($data);
        if ($plan->isDirty('next_date')) {
            $plan->day = $plan->next_date->day;
        }
        // Held to the same rules as the transactions it will produce.
        $plan->fill(Arr::only($this->finance->check($user, $plan->only(self::COPIED))->getAttributes(), ['currency', 'to_account_id', 'category_id']));
        $plan->save();

        return $plan->refresh()->load(Transaction::WITH);
    }

    /** Records the occurrence the user was looking at. A second click finds it already handled. */
    public function record(User $user, RecurringTransaction $plan, string $dueDate, array $changes): Transaction
    {
        return DB::transaction(function () use ($user, $plan, $dueDate, $changes) {
            $plan = $this->advance($plan, $dueDate);

            return $this->finance->save($user, null, $changes + ['date' => min($dueDate, $user->today()->toDateString())] + $plan->only(self::COPIED));
        });
    }

    public function skip(RecurringTransaction $plan, string $dueDate): RecurringTransaction
    {
        return DB::transaction(fn () => $this->advance($plan, $dueDate)->load(Transaction::WITH));
    }

    /** Missed occurrences are kept: each one is recorded or skipped by the user. */
    private function advance(RecurringTransaction $plan, string $dueDate): RecurringTransaction
    {
        $plan = RecurringTransaction::whereKey($plan->id)->lockForUpdate()->firstOrFail();
        abort_if($plan->next_date->toDateString() !== $dueDate, 409, 'Jadwal ini sudah diproses.');
        $plan->update(['next_date' => Recurrence::next($plan->next_date, $plan->frequency, $plan->day)]);

        return $plan;
    }
}
