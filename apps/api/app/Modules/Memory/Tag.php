<?php

namespace App\Modules\Memory;

use App\Shared\OwnedModel;

class Tag extends OwnedModel
{
    protected $table = 'memory_tags';

    protected $visible = ['id', 'name', 'memories_count'];

    public function memories()
    {
        return $this->belongsToMany(Memory::class, 'memory_tag_relations');
    }
}
