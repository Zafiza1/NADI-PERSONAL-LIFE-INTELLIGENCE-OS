<?php

namespace App\Modules\Projects;

use App\Modules\Identity\User;
use App\Shared\ApiRequest;

class MilestoneRequest extends ApiRequest
{
    public static function fields(User $user): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'completed' => ['boolean'],
            'position' => ['integer', 'between:0,1000'],
        ];
    }
}
