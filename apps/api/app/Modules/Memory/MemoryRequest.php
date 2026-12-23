<?php

namespace App\Modules\Memory;

use App\Modules\Identity\User;
use App\Shared\ApiRequest;
use Illuminate\Validation\Rule;

class MemoryRequest extends ApiRequest
{
    public static function fields(User $user): array
    {
        return [
            'type' => [Rule::in(Memory::TYPES)],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:100000'],
            'is_favorite' => ['boolean'],
            'archived' => ['boolean'],
            'project_id' => ['nullable', 'uuid', self::owned('projects', $user)],
            'goal_id' => ['nullable', 'uuid', self::owned('goals', $user)],
            'tags' => ['array', 'max:20'],
            'tags.*' => ['string', 'max:60'],
            'decision' => ['nullable', 'array:rationale,alternatives,decided_on,review_on'],
            'decision.rationale' => ['nullable', 'string', 'max:5000'],
            'decision.alternatives' => ['nullable', 'string', 'max:5000'],
            'decision.decided_on' => ['nullable', 'date_format:Y-m-d'],
            'decision.review_on' => ['nullable', 'date_format:Y-m-d'],
            'version' => ['integer', 'min:1'],
        ];
    }
}
