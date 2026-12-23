<?php

namespace App\Modules\Finance;

use App\Modules\Identity\User;
use App\Shared\ApiRequest;
use Illuminate\Validation\Rule;

class TransactionRequest extends ApiRequest
{
    public static function fields(User $user): array
    {
        return [
            'type' => ['required', Rule::in(['income', 'expense', 'transfer'])],
            'account_id' => ['required', 'uuid', self::owned('financial_accounts', $user)],
            'to_account_id' => ['nullable', 'uuid', self::owned('financial_accounts', $user)],
            'category_id' => ['nullable', 'uuid', self::owned('financial_categories', $user)],
            'goal_id' => ['nullable', 'uuid', self::owned('goals', $user)],
            'amount_minor' => ['required', 'integer', 'min:1', 'max:9000000000000'],
            'to_amount_minor' => ['nullable', 'integer', 'min:1', 'max:9000000000000'],
            'date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
