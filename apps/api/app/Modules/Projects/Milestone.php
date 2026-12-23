<?php

namespace App\Modules\Projects;

use App\Modules\LifeGraph\IsLifeNode;
use App\Shared\OwnedModel;

class Milestone extends OwnedModel
{
    use IsLifeNode;

    protected $table = 'project_milestones';

    protected $casts = ['due_date' => 'date:Y-m-d', 'completed_at' => 'datetime'];

    public function nodeType(): string
    {
        return 'milestone';
    }

    public function nodeTitle(): string
    {
        return $this->name;
    }
}
