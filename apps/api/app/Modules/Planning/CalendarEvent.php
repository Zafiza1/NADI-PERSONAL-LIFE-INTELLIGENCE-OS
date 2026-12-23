<?php

namespace App\Modules\Planning;

use App\Modules\Identity\User;
use App\Modules\LifeGraph\IsLifeNode;
use App\Shared\OwnedModel;
use Carbon\CarbonImmutable;

class CalendarEvent extends OwnedModel
{
    use IsLifeNode;

    protected $casts = ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime'];

    /** Events touching [from, to), in chronological order. */
    public static function between(User $user, CarbonImmutable $from, CarbonImmutable $to)
    {
        return self::ownedBy($user)->where('starts_at', '<', $to->utc())->where('ends_at', '>', $from->utc())->orderBy('starts_at');
    }

    public function nodeType(): string
    {
        return 'event';
    }

    public function nodeTitle(): string
    {
        return $this->title;
    }
}
