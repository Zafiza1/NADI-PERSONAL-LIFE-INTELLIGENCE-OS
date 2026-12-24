<?php

namespace App\Modules\Finance;

use App\Modules\Identity\User;
use App\Shared\ApiRequest;
use App\Shared\Recurrence;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class RecurringRequest extends ApiRequest
{
    public static function fields(User $user): array
    {
        return Arr::except(TransactionRequest::fields($user), ['date', 'notes', 'to_amount_minor']) + [
            'frequency' => ['required', Rule::in(Recurrence::RULES)],
            'next_date' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
