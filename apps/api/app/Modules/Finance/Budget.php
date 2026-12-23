<?php

namespace App\Modules\Finance;

use App\Shared\OwnedModel;

class Budget extends OwnedModel
{
    protected $casts = ['month' => 'date:Y-m-d'];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }
}
