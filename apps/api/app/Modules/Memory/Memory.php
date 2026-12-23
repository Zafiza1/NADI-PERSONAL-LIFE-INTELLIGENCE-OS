<?php

namespace App\Modules\Memory;

use App\Modules\LifeGraph\IsLifeNode;
use App\Modules\Projects\Goal;
use App\Modules\Projects\Project;
use App\Shared\OwnedModel;

class Memory extends OwnedModel
{
    use IsLifeNode;

    public const TYPES = ['note', 'idea', 'learning', 'reflection', 'decision', 'information'];

    public const WITH = ['tags:id,name', 'decision', 'project:id,name', 'goal:id,name'];

    protected $casts = ['is_favorite' => 'boolean', 'archived_at' => 'datetime'];

    protected $hidden = ['user_id', 'search'];

    public function tags()
    {
        return $this->belongsToMany(Tag::class, 'memory_tag_relations')->orderBy('name');
    }

    public function decision()
    {
        return $this->hasOne(Decision::class);
    }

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
        return 'memory';
    }

    public function nodeTitle(): string
    {
        return $this->title;
    }
}
