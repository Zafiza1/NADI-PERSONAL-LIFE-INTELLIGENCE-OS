<?php

namespace App\Modules\Finance;

use App\Modules\Identity\User;
use App\Shared\Recurrence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class RecurringService
{
    private const MONEY = ['type', 'account_id', 'to_account_id', 'category_id', 'goal_id', 'amount_minor', 'to_amount_minor', 'description', 'notes'];

    public function __construct(private FinanceService $finance) {}

    /** @param int|null $withinDays only schedules that fall due within this many days */
    public function list(User $user, ?int $withinDays = null): Collection
    {
        $today = $user->today();

        return RecurringTransaction::ownedBy($user)->with(Transaction::WITH)
            ->when($withinDays !== null, fn ($q) => $q->where('next_date', '<=', $today->addDays($withinDays)->toDateString()))
            ->orderBy('next_date')->orderBy('created_at')->get()
            ->map(fn (RecurringTransaction $r) => $r->toArray() + ['due' => $r->next_date->toDateString() <= $today->toDateString()]);
    }

    public function save(User $user, ?RecurringTransaction $schedule, array $data): RecurringTransaction
    {
        $schedule ??= tap(new RecurringTransaction, fn ($r) => $r->user_id = $user->id);
        // The same rules as a real transaction, so an occurrence never fails for a reason visible today.
        $money = $this->finance->validated($user, Arr::only($data, self::MONEY) + $schedule->only(self::MONEY));
        $schedule->fill($money->only([...self::MONEY, 'currency']) + Arr::only($data, ['frequency', 'next_date']));
        if ($schedule->isDirty('next_date')) {
            $schedule->anchor_day = $schedule->next_date->day;
        }
        $schedule->save();

        return $schedule->refresh()->load(Transaction::WITH);
    }

    /** Records the occurrence the user looked at, then moves the schedule on. A repeated request finds it already moved. */
    public function record(User $user, RecurringTransaction $schedule, array $data): Transaction
    {
        return DB::transaction(function () use ($user, $schedule, $data) {
            $schedule = $this->claim($schedule, $data['occurrence']);
            $saved = $this->finance->save($user, null, Arr::only($data, ['date', 'amount_minor', 'to_amount_minor']) + $schedule->only(self::MONEY));
            $this->advance($schedule);

            return $saved;
        });
    }

    public function skip(RecurringTransaction $schedule, string $occurrence): RecurringTransaction
    {
        return DB::transaction(fn () => $this->advance($this->claim($schedule, $occurrence)));
    }

    private function claim(RecurringTransaction $schedule, string $occurrence): RecurringTransaction
    {
        $schedule = RecurringTransaction::whereKey($schedule->id)->lockForUpdate()->firstOrFail();
        abort_if($schedule->next_date->toDateString() !== $occurrence, 409, 'Jadwal ini sudah diproses. Muat ulang untuk melihat tanggal berikutnya.');

        return $schedule;
    }

    private function advance(RecurringTransaction $schedule): RecurringTransaction
    {
        $schedule->next_date = Recurrence::next(CarbonImmutable::parse($schedule->next_date->toDateString()), $schedule->frequency, $schedule->anchor_day);
        $schedule->save();

        return $schedule->load(Transaction::WITH);
    }
}
