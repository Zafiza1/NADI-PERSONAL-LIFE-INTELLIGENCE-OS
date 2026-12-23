<?php

namespace App\Modules\Projects;

use App\Modules\Identity\User;
use App\Shared\ApiRequest;
use Illuminate\Validation\Rule;

class ProjectRequest extends ApiRequest
{
    public static function fields(User $user): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'goal_id' => ['nullable', 'uuid', self::owned('goals', $user)],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'deadline' => ['nullable', 'date_format:Y-m-d'],
            'status' => [Rule::in(['planned', 'active', 'on_hold', 'completed', 'cancelled'])],
            'progress_override' => ['nullable', 'integer', 'between:0,100'],
        ];
    }
}
