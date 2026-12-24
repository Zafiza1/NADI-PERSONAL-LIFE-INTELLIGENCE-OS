<?php

namespace App\Modules\Tasks;

use App\Modules\Identity\User;
use App\Modules\LifeGraph\LifeRelationship;
use App\Modules\Projects\Milestone;
use App\Modules\Timeline\LifeEventOccurred;
use App\Shared\Recurrence;
use App\Shared\VersionConflict;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TaskService
{
    private const PRIORITY_ORDER = "array_position(array['urgent','high','medium','low'], priority::text)";

    public function query(User $user, array $f = []): Builder
    {
        $today = $user->today()->toDateString();

        return Task::ownedBy($user)->with(['project:id,name', 'goal:id,name'])
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['priority'] ?? null, fn ($q, $v) => $q->where('priority', $v))
            ->when($f['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->when($f['project_id'] ?? null, fn ($q, $v) => $q->where('project_id', $v))
            ->when($f['goal_id'] ?? null, fn ($q, $v) => $q->where('goal_id', $v))
            ->when($f['due_from'] ?? null, fn ($q, $v) => $q->where('due_date', '>=', $v))
            ->when($f['due_to'] ?? null, fn ($q, $v) => $q->where('due_date', '<=', $v))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q
                ->where('title', 'ilike', $like = '%'.addcslashes($v, '%_\\').'%')->orWhere('description', 'ilike', $like)))
            ->when($f['scope'] ?? null, fn ($q, $v) => match ($v) {
                'open' => $q->whereIn('status', Task::OPEN),
                'overdue' => $q->whereIn('status', Task::OPEN)->where('due_date', '<', $today),
                'today' => $q->whereIn('status', Task::OPEN)->where('due_date', '<=', $today),
                'upcoming' => $q->whereIn('status', Task::OPEN)->where('due_date', '>', $today),
            })
            ->tap(fn ($q) => match ($f['sort'] ?? 'due') {
                'priority' => $q->orderByRaw(self::PRIORITY_ORDER)->orderByRaw('due_date asc nulls last'),
                'created' => $q->latest(),
                default => $q->orderByRaw('due_date asc nulls last')->orderByRaw(self::PRIORITY_ORDER),
            })->orderBy('id');
    }

    public function create(User $user, array $data): Task
    {
        unset($data['version']);
        if (($data['status'] ?? null) === 'completed') {
            $data['completed_at'] = now();
        }

        return DB::transaction(function () use ($user, $data) {
            $task = new Task($data);
            $task->user_id = $user->id;
            $this->reconcile($task);
            $task->save();
            $this->continueSeries($user, $task);
            LifeEventOccurred::dispatch($task, $task->status === 'completed' ? 'task.completed' : 'task.created', $task->title);

            return $task->refresh()->load(['project:id,name', 'goal:id,name']);
        });
    }

    public function update(Task $task, array $data): Task
    {
        return DB::transaction(function () use ($task, $data) {
            $task = Task::whereKey($task->id)->lockForUpdate()->with(['project:id,name', 'goal:id,name'])->firstOrFail();
            VersionConflict::check($task, $data['version'] ?? null);
            unset($data['version']);

            $task->fill($data);
            if ($statusChanged = $task->isDirty('status')) {
                $task->completed_at = $task->status === 'completed' ? now() : null;
            }
            $this->reconcile($task);
            if ($task->isDirty()) {
                $task->version++;
                $task->save();
            }
            if ($statusChanged && in_array($task->status, Task::OPEN)) {
                $this->withdrawNext($task);
            }
            $this->continueSeries($task->user, $task);
            if ($statusChanged && $task->status === 'completed') {
                LifeEventOccurred::dispatch($task, 'task.completed', $task->title);
            }

            return $task->refresh()->load(['project:id,name', 'goal:id,name']);
        });
    }

    /** The rule lives on one open task: completing it hands the rule to the next occurrence, today or later. */
    private function continueSeries(User $user, Task $task): void
    {
        if ($task->status !== 'completed' || ! $task->recurrence) {
            return;
        }
        $due = CarbonImmutable::parse($task->due_date->toDateString());
        $next = $due;
        do {
            $next = Recurrence::next($next, $task->recurrence, $task->recurrence_day);
        } while ($next->toDateString() < $user->today()->toDateString());

        $copy = $task->replicate(['completed_at', 'version'])->setRelations([]);
        $copy->status = 'pending';
        $copy->due_date = $next->toDateString();
        if ($task->start_date) {
            $copy->start_date = $next->subDays((int) abs($due->diffInDays($task->start_date->toDateString())))->toDateString();
        }
        $copy->recurred_from_id = $task->id;
        $copy->save();

        $task->recurrence = $task->recurrence_day = null;
        $task->save();
    }

    /** Undoing a completion takes back the next occurrence, unless the user has already worked with it. */
    private function withdrawNext(Task $task): void
    {
        $next = Task::where('user_id', $task->user_id)->where('recurred_from_id', $task->id)
            ->where('version', 1)->where('status', 'pending')->whereNotNull('recurrence')->lockForUpdate()->first();
        if (! $next || ! $task->due_date || LifeRelationship::where('from_id', $next->id)->orWhere('to_id', $next->id)->exists()) {
            return;
        }
        $task->recurrence = $next->recurrence;
        $task->recurrence_day = $next->recurrence_day;
        $task->save();
        $next->delete();
    }

    /** A milestone decides the project; a project change drops a milestone that no longer fits. */
    private function reconcile(Task $task): void
    {
        if ($task->start_date && $task->due_date && $task->due_date < $task->start_date) {
            throw ValidationException::withMessages(['due_date' => 'Tenggat tidak boleh sebelum tanggal mulai.']);
        }
        if (! $task->recurrence) {
            $task->recurrence_day = null;
        } elseif (! $task->due_date) {
            throw ValidationException::withMessages(['due_date' => 'Tugas berulang butuh tenggat.']);
        } elseif ($task->isDirty(['recurrence', 'due_date'])) {
            $task->recurrence_day = $task->due_date->day;
        }
        if (! $task->milestone_id) {
            return;
        }
        $projectId = Milestone::whereKey($task->milestone_id)->value('project_id');
        if ($task->isDirty('milestone_id')) {
            $task->project_id = $projectId;
        } elseif ($task->project_id !== $projectId) {
            $task->milestone_id = null;
        }
    }
}
