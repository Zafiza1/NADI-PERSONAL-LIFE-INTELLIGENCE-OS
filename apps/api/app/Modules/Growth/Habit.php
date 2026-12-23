<?php

namespace App\Modules\Growth;

use App\Modules\LifeGraph\IsLifeNode;
use App\Shared\OwnedModel;

class Habit extends OwnedModel
{
    use IsLifeNode;

    protected $casts = ['weekdays' => 'array', 'archived_at' => 'datetime'];

    public function logs()
    {
        return $this->hasMany(HabitLog::class);
    }

    public function routine()
    {
        return $this->belongsTo(Routine::class);
    }

    public function nodeType(): string
    {
        return 'habit';
    }

    public function nodeTitle(): string
    {
        return $this->name;
    }
}
