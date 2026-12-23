<?php

namespace App\Modules\Capture;

use App\Modules\Intelligence\Proposal;
use App\Modules\LifeGraph\IsLifeNode;
use App\Shared\OwnedModel;

class Capture extends OwnedModel
{
    use IsLifeNode;

    protected $casts = ['captured_at' => 'datetime'];

    public function proposals()
    {
        return $this->hasMany(Proposal::class)->orderBy('created_at')->orderBy('id');
    }

    public function nodeType(): string
    {
        return 'capture';
    }

    public function nodeTitle(): string
    {
        return $this->content;
    }
}
