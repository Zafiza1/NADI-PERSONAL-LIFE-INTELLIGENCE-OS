<?php

namespace App\Modules\Projects;

use App\Modules\Identity\User;
use App\Modules\Timeline\LifeEventOccurred;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProjectService
{
    /** Projects with their progress, computed in one query. */
    public function query(User $user): Builder
    {
        return Project::ownedBy($user)->withCount([
            'tasks as tasks_total' => fn ($q) => $q->where('status', '!=', 'cancelled'),
            'tasks as tasks_done' => fn ($q) => $q->where('status', 'completed'),
            'milestones as milestones_total',
            'milestones as milestones_done' => fn ($q) => $q->whereNotNull('completed_at'),
        ])->with('goal:id,name');
    }

    /**
     * Manual override wins; then completed tasks; then completed milestones.
     *
     * @return array{progress: int, progress_source: string}
     */
    public function progress(Project $p): array
    {
        return match (true) {
            $p->progress_override !== null => ['progress' => $p->progress_override, 'progress_source' => 'manual'],
            $p->status === 'completed' => ['progress' => 100, 'progress_source' => 'status'],
            $p->tasks_total > 0 => ['progress' => intdiv($p->tasks_done * 100, $p->tasks_total), 'progress_source' => 'tasks'],
            $p->milestones_total > 0 => ['progress' => intdiv($p->milestones_done * 100, $p->milestones_total), 'progress_source' => 'milestones'],
            default => ['progress' => 0, 'progress_source' => 'none'],
        };
    }

    public function present(Project $p): array
    {
        return $p->toArray() + $this->progress($p);
    }

    public function find(Project $project): array
    {
        return $this->present($this->query($project->user)->with('milestones')->findOrFail($project->id));
    }

    public function create(User $user, array $data): Project
    {
        $this->checkDates($data['start_date'] ?? null, $data['deadline'] ?? null);

        return DB::transaction(function () use ($user, $data) {
            $project = Project::createFor($user, $data);
            LifeEventOccurred::dispatch($project, 'project.created', $project->name);

            return $project;
        });
    }

    public function update(Project $project, array $data): Project
    {
        return DB::transaction(function () use ($project, $data) {
            $project->fill($data);
            $this->checkDates($project->start_date?->toDateString(), $project->deadline?->toDateString());
            $justCompleted = $project->isDirty('status') && $project->status === 'completed';
            $project->save();
            if ($justCompleted) {
                LifeEventOccurred::dispatch($project, 'project.completed', $project->name);
            }

            return $project;
        });
    }

    public function saveMilestone(Project $project, ?Milestone $milestone, array $data): Milestone
    {
        if (array_key_exists('completed', $data)) {
            $data['completed_at'] = $data['completed'] ? ($milestone?->completed_at ?? now()) : null;
            unset($data['completed']);
        }

        return DB::transaction(function () use ($project, $milestone, $data) {
            $wasDone = $milestone?->completed_at !== null;
            if ($milestone) {
                $milestone->update($data);
            } else {
                $milestone = Milestone::createFor($project->user, $data + ['project_id' => $project->id, 'position' => $project->milestones()->count()]);
            }
            if (! $wasDone && $milestone->completed_at) {
                LifeEventOccurred::dispatch($milestone, 'milestone.completed', $milestone->name);
            }

            return $milestone;
        });
    }

    public function deleteProject(Project $project): void
    {
        DB::transaction(function () use ($project) {
            $project->milestones->each->delete(); // through Eloquent, so their graph nodes go too
            $project->delete();                   // tasks, memories and events survive, unlinked by the FK
        });
    }

    /** @return Collection<int, array> goals with progress, without N+1 queries */
    public function goals(User $user, ?string $status = null, ?string $id = null): Collection
    {
        $goals = Goal::ownedBy($user)->with('lifeArea:id,name')
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($id, fn ($q) => $q->where('id', $id))
            ->orderByRaw("status = 'active' desc")->orderByRaw('target_date asc nulls last')->latest()->get();

        $projects = $this->query($user)->whereIn('goal_id', $goals->modelKeys())->where('status', '!=', 'cancelled')->get()->groupBy('goal_id');
        $saved = $this->savedPerGoal($goals->modelKeys());

        return $goals->map(function (Goal $g) use ($projects, $saved) {
            $own = $projects->get($g->id, collect());
            $amount = (int) ($saved[$g->id] ?? 0);
            [$progress, $source] = match (true) {
                $g->progress_override !== null => [$g->progress_override, 'manual'],
                $g->status === 'achieved' => [100, 'status'],
                $g->target_amount_minor > 0 => [max(0, min(100, intdiv($amount * 100, $g->target_amount_minor))), 'savings'],
                $own->isNotEmpty() => [intdiv($own->sum(fn ($p) => $this->progress($p)['progress']), $own->count()), 'projects'],
                default => [0, 'none'],
            };

            return $g->toArray() + [
                'progress' => $progress, 'progress_source' => $source,
                'projects_count' => $own->count(), 'saved_amount_minor' => $amount,
            ];
        });
    }

    /**
     * Money put toward a goal: linked income and transfers add, linked expenses subtract.
     * Only transactions in the goal's own currency count.
     */
    private function savedPerGoal(array $ids): Collection
    {
        return DB::table('financial_transactions as t')->join('goals as g', 'g.id', '=', 't.goal_id')
            ->whereIn('t.goal_id', $ids)->whereNull('t.deleted_at')->whereColumn('t.currency', 'g.currency')
            ->groupBy('t.goal_id')
            ->selectRaw("t.goal_id, SUM(CASE WHEN t.type = 'expense' THEN -t.amount_minor ELSE t.amount_minor END) AS total")
            ->pluck('total', 'goal_id');
    }

    public function saveGoal(User $user, ?Goal $goal, array $data): Goal
    {
        return DB::transaction(function () use ($user, $goal, $data) {
            if (! empty($data['target_amount_minor'])) {
                $data['currency'] = $goal?->currency ?? $user->settings->currency;
            }
            if (! $goal) {
                $goal = Goal::createFor($user, $data);
                LifeEventOccurred::dispatch($goal, 'goal.created', $goal->name);

                return $goal;
            }
            $goal->update($data);
            if ($goal->wasChanged(['status', 'progress_override', 'target_date', 'target_amount_minor', 'name'])) {
                LifeEventOccurred::dispatch($goal, $goal->wasChanged('status') && $goal->status === 'achieved' ? 'goal.achieved' : 'goal.updated', $goal->name);
            }

            return $goal;
        });
    }

    private function checkDates(?string $start, ?string $end): void
    {
        if ($start && $end && $end < $start) {
            throw ValidationException::withMessages(['deadline' => 'Tenggat tidak boleh sebelum tanggal mulai.']);
        }
    }
}
