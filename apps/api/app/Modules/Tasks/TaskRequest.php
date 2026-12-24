<?php

namespace App\Modules\Tasks;

use App\Modules\Identity\User;
use App\Shared\ApiRequest;
use App\Shared\Recurrence;
use Illuminate\Validation\Rule;

class TaskRequest extends ApiRequest
{
    public static function fields(User $user): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'status' => [Rule::in(['pending', 'in_progress', 'completed', 'cancelled'])],
            'priority' => [Rule::in(['low', 'medium', 'high', 'urgent'])],
            'category' => ['nullable', 'string', 'max:60'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'estimated_minutes' => ['nullable', 'integer', 'between:1,10080'],
            'recurrence' => ['nullable', Rule::in(Recurrence::FREQUENCIES)],
            'project_id' => ['nullable', 'uuid', self::owned('projects', $user)],
            'milestone_id' => ['nullable', 'uuid', self::owned('project_milestones', $user)],
            'goal_id' => ['nullable', 'uuid', self::owned('goals', $user)],
            'version' => ['integer', 'min:1'],
        ];
    }
}
