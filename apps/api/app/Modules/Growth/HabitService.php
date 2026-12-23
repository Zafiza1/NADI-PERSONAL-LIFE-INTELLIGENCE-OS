<?php

namespace App\Modules\Growth;

use App\Modules\Identity\User;
use App\Modules\Timeline\LifeEvent;
use App\Modules\Timeline\LifeEventOccurred;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class HabitService
{
    private const HISTORY_DAYS = 400;

    public function list(User $user, bool $archived = false): Collection
    {
        $today = $user->today();

        return Habit::ownedBy($user)->with(['routine:id,name,time_of_day',
            'logs' => fn ($q) => $q->where('date', '>=', $today->subDays(self::HISTORY_DAYS)->toDateString())])
            ->when(true, fn ($q) => $archived ? $q->whereNotNull('archived_at') : $q->whereNull('archived_at'))
            ->orderBy('created_at')->get()->map(fn (Habit $h) => $this->present($h, $today));
    }

    private function present(Habit $habit, CarbonImmutable $today): array
    {
        $done = $habit->logs->mapWithKeys(fn ($l) => [$l->date->toDateString() => true])->all();
        $week = collect(range(6, 0))->map(function ($i) use ($today, $habit, $done) {
            $d = $today->subDays($i);

            return ['date' => $d->toDateString(), 'scheduled' => in_array($d->isoWeekday(), $habit->weekdays), 'done' => isset($done[$d->toDateString()])];
        })->all();

        return collect($habit->toArray())->except('logs')->all() + [
            'scheduled_today' => in_array($today->isoWeekday(), $habit->weekdays),
            'done_today' => isset($done[$today->toDateString()]),
            'streak' => self::streak($habit->weekdays, $done, $today), 'week' => $week,
        ];
    }

    /**
     * Consecutive scheduled days completed, counting back from today. Unscheduled days do not break
     * the streak, and today only counts once done.
     *
     * @param  list<int>  $weekdays
     * @param  array<string, true>  $done
     */
    public static function streak(array $weekdays, array $done, CarbonImmutable $today): int
    {
        $streak = 0;
        for ($i = 0; $i <= self::HISTORY_DAYS; $i++) {
            $day = $today->subDays($i);
            if (! in_array($day->isoWeekday(), $weekdays)) {
                continue;
            }
            if (isset($done[$day->toDateString()])) {
                $streak++;
            } elseif ($i > 0) {
                break;
            }
        }

        return $streak;
    }

    public function setDone(Habit $habit, string $date, bool $done): void
    {
        DB::transaction(function () use ($habit, $date, $done) {
            if (! $done) {
                HabitLog::where(['habit_id' => $habit->id, 'date' => $date])->delete();
                LifeEvent::where(['node_id' => $habit->id, 'kind' => 'habit.completed', 'meta->date' => $date])->delete();

                return;
            }
            $inserted = DB::table('habit_logs')->insertOrIgnore([
                'id' => (string) str()->uuid7(), 'user_id' => $habit->user_id, 'habit_id' => $habit->id, 'date' => $date,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($inserted) {
                LifeEventOccurred::dispatch($habit, 'habit.completed', $habit->name, ['date' => $date]);
            }
        });
    }
}
