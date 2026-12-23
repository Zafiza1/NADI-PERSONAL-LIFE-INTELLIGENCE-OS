<?php

namespace App\Modules\Tasks;

use App\Modules\Identity\User;
use App\Modules\Projects\Milestone;
use App\Modules\Timeline\LifeEventOccurred;
use App\Shared\VersionConflict;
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
            if ($statusChanged && $task->status === 'completed') {
                LifeEventOccurred::dispatch($task, 'task.completed', $task->title);
            }

            return $task->refresh()->load(['project:id,name', 'goal:id,name']);
        });
    }

    /** A milestone decides the project; a project change drops a milestone that no longer fits. */
    private function reconcile(Task $task): void
    {
        if ($task->start_date && $task->due_date && $task->due_date < $task->start_date) {
            throw ValidationException::withMessages(['due_date' => 'Tenggat tidak boleh sebelum tanggal mulai.']);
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
