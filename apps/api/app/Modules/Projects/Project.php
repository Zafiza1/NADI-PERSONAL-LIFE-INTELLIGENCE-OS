<?php

namespace App\Modules\Projects;

use App\Modules\LifeGraph\IsLifeNode;
use App\Modules\Tasks\Task;
use App\Shared\OwnedModel;

class Project extends OwnedModel
{
    use IsLifeNode;

    protected $casts = ['start_date' => 'date:Y-m-d', 'deadline' => 'date:Y-m-d'];

    public function goal()
    {
        return $this->belongsTo(Goal::class);
    }

    public function milestones()
    {
        return $this->hasMany(Milestone::class)->orderBy('position')->orderBy('created_at');
    }

    public function tasks()
    {
        return $this->hasMany(Task::class);
    }

    public function nodeType(): string
    {
        return 'project';
    }

    public function nodeTitle(): string
    {
        return $this->name;
    }
}
