<?php

namespace App\Modules\Capture;

use App\Modules\Identity\User;
use App\Shared\ApiRequest;
use Illuminate\Validation\Rule;

class CaptureRequest extends ApiRequest
{
    public static function fields(User $user): array
    {
        return [
            'content' => ['required', 'string', 'max:5000'],
            'source' => [Rule::in(['text', 'quick', 'offline'])],
            'captured_at' => ['nullable', 'date', 'before:+1 day'],
        ];
    }
}
