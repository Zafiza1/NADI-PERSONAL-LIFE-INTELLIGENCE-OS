<?php

namespace App\Modules\LifeGraph;

use App\Shared\OwnedModel;

class LifeNode extends OwnedModel
{
    protected $guarded = [];

    protected $visible = ['id', 'type', 'title', 'updated_at'];
}
