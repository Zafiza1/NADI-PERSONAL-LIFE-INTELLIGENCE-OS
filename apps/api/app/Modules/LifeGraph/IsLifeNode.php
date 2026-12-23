<?php

namespace App\Modules\LifeGraph;

/** Keeps the life_nodes registry in step with the record. Deleting a node cascades to its links and history. */
trait IsLifeNode
{
    abstract public function nodeType(): string;

    abstract public function nodeTitle(): string;

    protected static function bootIsLifeNode(): void
    {
        static::created(fn (self $m) => LifeNode::create([
            'id' => $m->id, 'user_id' => $m->user_id, 'type' => $m->nodeType(), 'title' => str($m->nodeTitle())->limit(250),
        ]));
        static::updated(fn (self $m) => LifeNode::where('id', $m->id)->update(['title' => str($m->nodeTitle())->limit(250)]));
        static::deleted(fn (self $m) => LifeNode::where('id', $m->id)->delete());
    }
}
