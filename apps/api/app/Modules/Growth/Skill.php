<?php

namespace App\Modules\Growth;

use App\Modules\Projects\Goal;
use App\Shared\OwnedModel;

class Skill extends OwnedModel
{
    public function goal()
    {
        return $this->belongsTo(Goal::class);
    }
}
