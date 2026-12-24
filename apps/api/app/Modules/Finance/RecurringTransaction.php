<?php

namespace App\Modules\Finance;

use App\Modules\Projects\Goal;
use App\Shared\OwnedModel;

/** A schedule, not money: balances and reports only change once an occurrence is recorded. */
class RecurringTransaction extends OwnedModel
{
    protected $casts = ['next_date' => 'date:Y-m-d'];

    protected $hidden = ['user_id', 'anchor_day'];

    public function account()
    {
        return $this->belongsTo(Account::class);
    }

    public function toAccount()
    {
        return $this->belongsTo(Account::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function goal()
    {
        return $this->belongsTo(Goal::class);
    }
}
