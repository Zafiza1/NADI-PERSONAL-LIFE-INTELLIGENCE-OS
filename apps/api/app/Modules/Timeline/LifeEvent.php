<?php

namespace App\Modules\Timeline;

use App\Modules\LifeGraph\LifeNode;
use App\Shared\OwnedModel;

class LifeEvent extends OwnedModel
{
    public $timestamps = false;

    protected $casts = ['meta' => 'array', 'occurred_at' => 'datetime'];

    public function node()
    {
        return $this->belongsTo(LifeNode::class);
    }
}
