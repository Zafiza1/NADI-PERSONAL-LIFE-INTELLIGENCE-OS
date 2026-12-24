<?php

namespace App\Modules\Tasks;

use App\Modules\Identity\User;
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
    private const DETAIL = ['project:id,name', 'goal:id,name', 'next:id,recurs_from_id,due_date'];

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
            $this->syncNext($user, $task);

            return $task->refresh()->load(self::DETAIL);
        });
    }

    /**
     * Applies an edit made offline. A field conflicts only when it changed here too and to something else,
     * so edits to different fields from two devices both survive.
     *
     * @param  array{id: string, changes: array, base: array, changed_at: string}  $edit
     */
    public function merge(User $user, array $edit): Task
    {
        return DB::transaction(function () use ($user, $edit) {
            $task = Task::ownedBy($user)->whereKey($edit['id'])->lockForUpdate()->first()
                ?? throw ValidationException::withMessages(['id' => 'Tugas ini sudah dihapus.']);
            $now = $task->toArray();
            $same = fn ($a, $b) => (string) $a === (string) $b;
            foreach ($edit['changes'] as $field => $value) {
                if (! $same($now[$field] ?? null, $value) && ! $same($now[$field] ?? null, $edit['base'][$field] ?? null)) {
                    throw new VersionConflict($task->load(self::DETAIL));
                }
            }

            return $this->update($task, $edit['changes'], CarbonImmutable::parse($edit['changed_at'])->utc()->min(now()));
        });
    }

    /** @param CarbonImmutable|null $at when the user made the change, if that was before now */
    public function update(Task $task, array $data, ?CarbonImmutable $at = null): Task
    {
        return DB::transaction(function () use ($task, $data, $at) {
            $task = Task::whereKey($task->id)->lockForUpdate()->with(['project:id,name', 'goal:id,name'])->firstOrFail();
            VersionConflict::check($task, $data['version'] ?? null);
            unset($data['version']);

            $task->fill($data);
            if ($statusChanged = $task->isDirty('status')) {
                $task->completed_at = $task->status === 'completed' ? ($at ?? now()) : null;
            }
            $this->reconcile($task);
            if ($task->isDirty()) {
                $task->version++;
                $task->save();
            }
            if ($statusChanged && $task->status === 'completed') {
                LifeEventOccurred::dispatch($task, 'task.completed', $task->title, at: $at);
            }
            if ($statusChanged) {
                $this->syncNext($task->user, $task);
                $task->unsetRelation('user');
            }

            return $task->refresh()->load(self::DETAIL);
        });
    }

    /** Completing a recurring task creates the next one; reopening it takes an untouched one back. */
    private function syncNext(User $user, Task $task): void
    {
        $next = $task->next()->first();
        if ($task->status !== 'completed') {
            if ($next && $next->version === 1 && $next->status === 'pending') {
                $next->delete();
            }

            return;
        }
        if (! $task->recurrence || $next) {
            return;
        }
        $due = Recurrence::next($task->due_date, $task->recurrence, $task->recurrence_day, $user->today());
        $copy = new Task($task->only(['title', 'description', 'priority', 'category', 'estimated_minutes', 'project_id', 'goal_id', 'recurrence', 'recurrence_day']) + [
            'status' => 'pending', 'due_date' => $due, 'recurs_from_id' => $task->id,
            'start_date' => $task->start_date ? CarbonImmutable::parse($due)->subDays((int) $task->start_date->diffInDays($task->due_date))->toDateString() : null,
        ]);
        $copy->user_id = $user->id;
        $copy->save();
    }

    /** A milestone decides the project; a project change drops a milestone that no longer fits. */
    private function reconcile(Task $task): void
    {
        if ($task->start_date && $task->due_date && $task->due_date < $task->start_date) {
            throw ValidationException::withMessages(['due_date' => 'Tenggat tidak boleh sebelum tanggal mulai.']);
        }
        if ($task->recurrence && ! $task->due_date) {
            throw ValidationException::withMessages(['due_date' => 'Tugas berulang butuh tenggat pertama.']);
        }
        if ($task->recurrence && (! $task->recurrence_day || $task->isDirty('due_date'))) {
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
