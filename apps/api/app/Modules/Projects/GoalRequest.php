<?php

namespace App\Modules\Projects;

use App\Modules\Identity\User;
use App\Shared\ApiRequest;
use Illuminate\Validation\Rule;

class GoalRequest extends ApiRequest
{
    public static function fields(User $user): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'life_area_id' => ['nullable', 'uuid', self::owned('life_areas', $user)],
            'target_date' => ['nullable', 'date_format:Y-m-d'],
            'status' => [Rule::in(['active', 'paused', 'achieved', 'dropped'])],
            'progress_override' => ['nullable', 'integer', 'between:0,100'],
            'target_amount_minor' => ['nullable', 'integer', 'min:1', 'max:9000000000000000'],
        ];
    }
}
