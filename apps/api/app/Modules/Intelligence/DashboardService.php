<?php

namespace App\Modules\Intelligence;

use App\Modules\Capture\Capture;
use App\Modules\Finance\FinanceService;
use App\Modules\Finance\RecurringService;
use App\Modules\Growth\HabitService;
use App\Modules\Identity\User;
use App\Modules\Memory\Decision;
use App\Modules\Memory\Memory;
use App\Modules\Planning\CalendarEvent;
use App\Modules\Projects\ProjectService;
use App\Modules\Simulation\ScheduleAnalyzer;
use App\Modules\Tasks\Task;
use App\Modules\Tasks\TaskService;
use App\Modules\Timeline\LifeEvent;

final class DashboardService
{
    public function __construct(
        private TaskService $tasks, private FinanceService $finance, private ProjectService $projects,
        private HabitService $habits, private ScheduleAnalyzer $schedule, private RecurringService $recurring,
    ) {}

    public function today(User $user): array
    {
        $today = $user->today();
        $date = $today->toDateString();
        $finance = $this->finance->summary($user);
        $data = [
            'date' => $date,
            'priorities' => $this->priorities($user),
            'upcoming' => $this->tasks->query($user, ['scope' => 'upcoming', 'due_to' => $today->addDays(7)->toDateString()])->limit(5)->get(),
            'counts' => [
                'overdue' => $this->tasks->query($user, ['scope' => 'overdue'])->count(),
                'open' => $this->tasks->query($user, ['scope' => 'open'])->count(),
                'inbox' => Capture::ownedBy($user)->whereIn('status', ['inbox', 'proposed'])->count(),
            ],
            'schedule' => CalendarEvent::between($user, $today, $today->addDay())->get(),
            'conflicts' => $this->schedule->conflicts($user, $today, $today->addDay()),
            'projects' => $this->projects->query($user)->where('status', 'active')->orderByRaw('deadline asc nulls last')->limit(4)->get()
                ->map(fn ($p) => $this->projects->present($p)),
            'goals' => $this->projects->goals($user, 'active')->take(4)->values(),
            'finance' => collect($finance)->except(['trend', 'by_category'])->all() + [
                'today' => $this->finance->totals($user, $date, $date, $finance['currency']),
                'budget_alerts' => $this->finance->budgets($user)->whereIn('level', ['near', 'over'])->values(),
            ],
            'recurring' => $this->recurring->query($user)->where('next_date', '<=', $today->addDays(7)->toDateString())->limit(10)->get(),
            'memories' => Memory::ownedBy($user)->whereNull('archived_at')->latest()->limit(3)->get(['id', 'type', 'title', 'created_at']),
            'habits' => $this->habits->list($user)->where('scheduled_today', true)->values(),
            'activity' => LifeEvent::ownedBy($user)->with('node')->whereBetween('occurred_at', [$today->utc(), $today->addDay()->utc()])
                ->orderBy('occurred_at')->limit(100)->get(),
        ];
        $data['workload'] = $this->schedule->workload($user, $today, 1)['days'][0];
        $data['recommendations'] = $this->recommendations($user, $data);

        return $data;
    }

    /** Due or overdue first, then urgent and high-priority work, up to five. */
    private function priorities(User $user)
    {
        $today = $user->today()->toDateString();

        return $this->tasks->query($user, ['scope' => 'open'])->reorder()
            ->where(fn ($q) => $q->where('due_date', '<=', $today)->orWhereIn('priority', ['urgent', 'high'])->orWhere('status', 'in_progress'))
            ->orderByRaw('(due_date <= ?) desc nulls last', [$today])
            ->orderByRaw("array_position(array['urgent','high','medium','low'], priority::text)")
            ->orderByRaw('due_date asc nulls last')->limit(5)->get();
    }

    /** Rule-based, each one pointing at the data behind it. */
    private function recommendations(User $user, array $d): array
    {
        $r = [];
        if ($d['conflicts']) {
            [$a, $b] = $d['conflicts'][0]['events'];
            $r[] = ['level' => 'warning', 'text' => "Jadwal bentrok: {$a['title']} dan {$b['title']} ({$d['conflicts'][0]['overlap_minutes']} menit).", 'to' => '/planning/calendar'];
        }
        if ($d['workload']['level'] === 'over') {
            $r[] = ['level' => 'warning', 'text' => "Beban hari ini {$d['workload']['percent']}% dari kapasitas. Pertimbangkan memindahkan sesuatu.", 'to' => '/impact'];
        }
        foreach ($d['finance']['budget_alerts']->take(2) as $b) {
            $name = $b['category']['name'] ?? 'total';
            $r[] = ['level' => $b['level'] === 'over' ? 'danger' : 'warning', 'text' => "Anggaran $name terpakai {$b['percent']}%.", 'to' => '/finance/budgets'];
        }
        foreach ($d['recurring']->filter(fn ($p) => $p->next_date->toDateString() <= $d['date'])->take(3) as $p) {
            $late = $p->next_date->toDateString() < $d['date'];
            $r[] = ['level' => $late ? 'warning' : 'info', 'text' => "$p->description ".($late ? 'belum dicatat sejak '.$p->next_date->locale('id')->isoFormat('D MMMM').'.' : 'jatuh tempo hari ini.'), 'to' => '/finance/recurring'];
        }
        if ($d['counts']['overdue']) {
            $r[] = ['level' => 'warning', 'text' => "{$d['counts']['overdue']} tugas melewati tenggat. Selesaikan atau jadwalkan ulang.", 'to' => '/planning?scope=overdue'];
        }
        if ($d['counts']['inbox']) {
            $r[] = ['level' => 'info', 'text' => "{$d['counts']['inbox']} tangkapan menunggu ditinjau.", 'to' => '/capture'];
        }
        $reviews = Decision::where('user_id', $user->id)->where('review_on', '<=', $d['date'])->pluck('memory_id');
        if ($reviews->isNotEmpty()) {
            $r[] = ['level' => 'info', 'text' => $reviews->count().' keputusan sudah waktunya ditinjau.', 'to' => '/memory/'.$reviews->first()];
        }

        return $r;
    }

    /** The evening review: what the records of one day (or a range) say, nothing inferred. */
    public function review(User $user, int $days = 1): array
    {
        $to = $user->today()->addDay();
        $from = $to->subDays($days);
        $range = [$from->toDateString(), $to->subDay()->toDateString()];

        return [
            'from' => $range[0], 'to' => $range[1],
            'completed' => Task::ownedBy($user)->whereBetween('completed_at', [$from->utc(), $to->utc()])->orderBy('completed_at')->limit(50)->get(['id', 'title', 'completed_at']),
            'incomplete' => $this->tasks->query($user, ['scope' => 'open', 'due_to' => $range[1]])->limit(20)->get(['id', 'title', 'status', 'due_date', 'priority', 'project_id', 'goal_id']),
            'finance' => $this->finance->totals($user, ...$range, currency: $user->settings->currency) + ['currency' => $user->settings->currency],
            'memories' => Memory::ownedBy($user)->whereBetween('created_at', [$from->utc(), $to->utc()])->latest()->limit(20)->get(['id', 'type', 'title']),
            'habits_done' => LifeEvent::ownedBy($user)->where('kind', 'habit.completed')->whereBetween('occurred_at', [$from->utc(), $to->utc()])->count(),
            'next' => $this->tasks->query($user, ['scope' => 'upcoming'])->limit(3)->get(['id', 'title', 'status', 'due_date', 'priority', 'project_id', 'goal_id']),
        ];
    }
}
