<?php

namespace App\Modules\Growth;

use App\Shared\OwnedModel;

class HabitLog extends OwnedModel
{
    protected $casts = ['date' => 'date:Y-m-d'];
}
