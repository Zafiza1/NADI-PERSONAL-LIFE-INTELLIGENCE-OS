<?php

namespace App\Modules\Finance;

use App\Shared\OwnedModel;

class Account extends OwnedModel
{
    protected $table = 'financial_accounts';

    protected $casts = ['archived_at' => 'datetime'];
}
