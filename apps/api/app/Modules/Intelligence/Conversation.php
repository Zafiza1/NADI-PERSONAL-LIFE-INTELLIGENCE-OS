<?php

namespace App\Modules\Intelligence;

use App\Shared\OwnedModel;

class Conversation extends OwnedModel
{
    protected $table = 'ai_conversations';

    public function messages()
    {
        return $this->hasMany(Message::class)->orderBy('created_at')->orderBy('id');
    }
}
