<?php

namespace App\Modules\Synchronization;

use App\Shared\OwnedModel;

class SyncOperation extends OwnedModel
{
    protected $casts = ['result' => 'array'];
}
