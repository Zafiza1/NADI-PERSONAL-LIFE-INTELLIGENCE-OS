<?php

namespace App\Modules\Tasks;

use App\Shared\ApiController;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TaskController extends ApiController
{
    public function __construct(private TaskService $tasks) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'in_progress', 'completed', 'cancelled'])],
            'priority' => ['nullable', Rule::in(['low', 'medium', 'high', 'urgent'])],
            'scope' => ['nullable', Rule::in(['open', 'overdue', 'today', 'upcoming'])],
            'sort' => ['nullable', Rule::in(['due', 'priority', 'created'])],
            'category' => ['nullable', 'string', 'max:60'], 'q' => ['nullable', 'string', 'max:100'],
            'project_id' => ['nullable', 'uuid'], 'goal_id' => ['nullable', 'uuid'],
            'due_from' => ['nullable', 'date_format:Y-m-d'], 'due_to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return $this->page($this->tasks->query($this->user(), $filters)->paginate($this->perPage($request)));
    }

    public function store(TaskRequest $request)
    {
        return $this->created($this->tasks->create($this->user(), $request->validated()));
    }

    public function show(Task $task)
    {
        return $this->ok($task->load(['project:id,name', 'goal:id,name']));
    }

    public function update(TaskRequest $request, Task $task)
    {
        return $this->ok($this->tasks->update($task, $request->validated()));
    }

    public function destroy(Task $task)
    {
        $task->delete();

        return $this->noContent();
    }
}
