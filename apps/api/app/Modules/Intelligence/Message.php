<?php

namespace App\Modules\Intelligence;

use App\Shared\OwnedModel;

class Message extends OwnedModel
{
    protected $table = 'ai_messages';

    protected $casts = ['sources' => 'array'];

    public function proposals()
    {
        return $this->hasMany(Proposal::class);
    }
}
