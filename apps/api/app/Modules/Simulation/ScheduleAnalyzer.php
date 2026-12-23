<?php

namespace App\Modules\Simulation;

use App\Modules\Identity\User;
use App\Modules\Planning\CalendarEvent;
use App\Modules\Projects\Milestone;
use App\Modules\Projects\Project;
use App\Modules\Tasks\Task;
use Carbon\CarbonImmutable;

/** Deterministic schedule arithmetic. No predictions: every number follows from stored records and stated assumptions. */
final class ScheduleAnalyzer
{
    /** @return list<array> pairs of calendar events that overlap in time */
    public function conflicts(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $events = CalendarEvent::between($user, $from, $to)->get()->all();
        $pairs = [];
        foreach ($events as $i => $a) {
            for ($j = $i + 1; $j < count($events) && $events[$j]->starts_at < $a->ends_at; $j++) {
                $b = $events[$j];
                $pairs[] = [
                    'events' => [$a->only(['id', 'title', 'starts_at', 'ends_at']), $b->only(['id', 'title', 'starts_at', 'ends_at'])],
                    'overlap_minutes' => (int) $b->starts_at->diffInMinutes(min($a->ends_at, $b->ends_at)),
                ];
            }
        }

        return $pairs;
    }

    /** @return list<array> */
    public function clashesWith(CalendarEvent $event): array
    {
        return CalendarEvent::between($event->user, $event->starts_at, $event->ends_at)->where('id', '!=', $event->id)
            ->get()->map->only(['id', 'title', 'starts_at', 'ends_at'])->all();
    }

    /**
     * Load per day against the user's daily capacity. A task's estimate is spread evenly from its start
     * (or today) to its due date; overdue work lands on today.
     *
     * @param  list<array{start: CarbonImmutable, days: int, minutes_per_day: int}>  $extra  hypothetical work
     */
    public function workload(User $user, CarbonImmutable $from, int $days, array $extra = []): array
    {
        $today = $user->today();
        $capacity = $user->settings->daily_capacity_minutes;
        $default = config('nadi.default_task_minutes');
        $load = [];
        for ($i = 0; $i < $days; $i++) {
            $load[$from->addDays($i)->toDateString()] = ['task' => 0, 'event' => 0, 'extra' => 0];
        }
        $end = $from->addDays($days);

        $tasks = Task::ownedBy($user)->whereIn('status', Task::OPEN)->get(['id', 'title', 'start_date', 'due_date', 'estimated_minutes']);
        $unscheduled = ['count' => 0, 'minutes' => 0];
        $assumed = 0;
        foreach ($tasks as $task) {
            $minutes = $task->estimated_minutes ?? $default;
            $assumed += $task->estimated_minutes === null ? 1 : 0;
            if (! $task->due_date) {
                $unscheduled['count']++;
                $unscheduled['minutes'] += $minutes;

                continue;
            }
            $due = max($today, CarbonImmutable::parse($task->due_date->toDateString(), $today->tz));
            $start = min($due, max($today, CarbonImmutable::parse(($task->start_date ?? $today)->toDateString(), $today->tz)));
            $span = (int) round($start->diffInDays($due)) + 1;
            for ($i = 0; $i < $span; $i++) {
                $key = $start->addDays($i)->toDateString();
                if (isset($load[$key])) {
                    $load[$key]['task'] += intdiv($minutes, $span) + ($i < $minutes % $span ? 1 : 0);
                }
            }
        }

        $events = CalendarEvent::between($user, $from, $end)->get();
        foreach (array_keys($load) as $key) {
            $dayStart = CarbonImmutable::parse($key, $today->tz);
            $load[$key]['event'] = $this->busyMinutes($events, $dayStart, $dayStart->addDay());
        }
        foreach ($extra as $work) {
            for ($i = 0; $i < $work['days']; $i++) {
                $key = $work['start']->addDays($i)->toDateString();
                if (isset($load[$key])) {
                    $load[$key]['extra'] += $work['minutes_per_day'];
                }
            }
        }

        $result = [];
        foreach ($load as $date => $l) {
            $total = $l['task'] + $l['event'] + $l['extra'];
            $percent = intdiv($total * 100, $capacity);
            $result[] = [
                'date' => $date, 'task_minutes' => $l['task'], 'event_minutes' => $l['event'], 'extra_minutes' => $l['extra'],
                'total_minutes' => $total, 'percent' => $percent,
                'level' => match (true) {
                    $total > $capacity => 'over', $percent >= 80 => 'high', default => 'ok'
                },
            ];
        }

        return [
            'days' => $result, 'capacity_minutes' => $capacity,
            'overloaded_days' => count(array_filter($result, fn ($d) => $d['level'] === 'over')),
            'unscheduled' => $unscheduled,
            'tasks_considered' => $tasks->count(), 'tasks_without_estimate' => $assumed, 'events_considered' => $events->count(),
            'assumptions' => array_values(array_filter([
                "Kapasitas harian $capacity menit, sama untuk setiap hari (ubah di Settings).",
                'Estimasi tugas dibagi rata dari tanggal mulai (atau hari ini) sampai tenggat; tugas terlambat dihitung hari ini.',
                $assumed ? "$assumed tugas tanpa estimasi dianggap $default menit." : null,
                $unscheduled['count'] ? "{$unscheduled['count']} tugas tanpa tenggat tidak dihitung." : null,
            ])),
        ];
    }

    /** Minutes covered by at least one event, so overlapping events are not counted twice. */
    private function busyMinutes(iterable $events, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $busy = 0;
        $cursor = $from;
        foreach ($events as $e) {
            $start = max($cursor, $e->starts_at);
            $end = min($to, $e->ends_at);
            if ($end > $start) {
                $busy += (int) $start->diffInMinutes($end);
                $cursor = $end;
            }
        }

        return $busy;
    }

    /** Open tasks, milestones and projects due within the window, overdue ones included. */
    public function deadlines(User $user, int $days): array
    {
        $today = $user->today();
        $until = $today->addDays($days)->toDateString();
        $row = fn ($type, $id, $title, $date) => [
            'type' => $type, 'id' => $id, 'title' => $title, 'date' => $date->toDateString(),
            'days_left' => (int) round($today->diffInDays(CarbonImmutable::parse($date->toDateString(), $today->tz), false)),
        ];

        return collect()
            ->concat(Task::ownedBy($user)->whereIn('status', Task::OPEN)->where('due_date', '<=', $until)->get()
                ->map(fn ($t) => $row('task', $t->id, $t->title, $t->due_date)))
            ->concat(Milestone::ownedBy($user)->whereNull('completed_at')->where('due_date', '<=', $until)->get()
                ->map(fn ($m) => $row('milestone', $m->id, $m->name, $m->due_date) + ['project_id' => $m->project_id]))
            ->concat(Project::ownedBy($user)->whereIn('status', ['planned', 'active'])->where('deadline', '<=', $until)->get()
                ->map(fn ($p) => $row('project', $p->id, $p->name, $p->deadline)))
            ->sortBy('date')->values()->all();
    }
}
