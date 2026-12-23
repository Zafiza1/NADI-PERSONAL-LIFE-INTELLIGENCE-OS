<?php

namespace App\Modules\Planning;

use App\Modules\Identity\User;
use App\Shared\ApiRequest;

class CalendarEventRequest extends ApiRequest
{
    public static function fields(User $user): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'location' => ['nullable', 'string', 'max:255'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date'],
            'project_id' => ['nullable', 'uuid', self::owned('projects', $user)],
        ];
    }
}
