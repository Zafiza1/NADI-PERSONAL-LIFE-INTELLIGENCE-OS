<?php

namespace App\Modules\Intelligence;

use App\Modules\Capture\Capture;
use App\Shared\OwnedModel;

class Proposal extends OwnedModel
{
    protected $table = 'ai_action_proposals';

    protected $casts = ['payload' => 'array', 'questions' => 'array', 'decided_at' => 'datetime'];

    public function capture()
    {
        return $this->belongsTo(Capture::class);
    }
}
