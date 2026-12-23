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

    protected $hidden = ['user_id', 'recurrence_day', 'recurs_from_id'];

    protected $casts = ['start_date' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d', 'completed_at' => 'datetime'];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    /** The occurrence created when this one was completed. */
    public function next()
    {
        return $this->hasOne(self::class, 'recurs_from_id');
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
