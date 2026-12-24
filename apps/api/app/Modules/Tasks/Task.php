<?php

namespace App\Modules\Tasks;

use App\Modules\LifeGraph\IsLifeNode;
use App\Modules\Projects\Goal;
use App\Modules\Projects\Project;
use App\Shared\OwnedModel;

class Task extends OwnedModel
{
    use IsLifeNode;

    public const OPEN = ['pending', 'in_progress'];

    protected $hidden = ['user_id', 'recurrence_day', 'recurred_from_id'];

    protected $casts = ['start_date' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d', 'completed_at' => 'datetime'];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function goal()
    {
        return $this->belongsTo(Goal::class);
    }

    public function nodeType(): string
    {
        return 'task';
    }

    public function nodeTitle(): string
    {
        return $this->title;
    }
}
