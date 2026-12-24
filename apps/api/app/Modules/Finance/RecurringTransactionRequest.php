<?php

namespace App\Modules\Finance;

use App\Modules\Identity\User;
use App\Shared\ApiRequest;
use App\Shared\Recurrence;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class RecurringTransactionRequest extends ApiRequest
{
    public static function fields(User $user): array
    {
        return Arr::except(TransactionRequest::fields($user), 'date') + [
            'frequency' => ['required', Rule::in(Recurrence::FREQUENCIES)],
            'next_date' => ['required', 'date_format:Y-m-d'],
        ];
    }
}
