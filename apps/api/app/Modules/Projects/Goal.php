<?php

namespace App\Modules\Projects;

use App\Modules\LifeGraph\IsLifeNode;
use App\Shared\OwnedModel;

class Goal extends OwnedModel
{
    use IsLifeNode;

    protected $casts = ['target_date' => 'date:Y-m-d'];

    public function lifeArea()
    {
        return $this->belongsTo(LifeArea::class);
    }

    public function projects()
    {
        return $this->hasMany(Project::class);
    }

    public function nodeType(): string
    {
        return 'goal';
    }

    public function nodeTitle(): string
    {
        return $this->name;
    }
}
