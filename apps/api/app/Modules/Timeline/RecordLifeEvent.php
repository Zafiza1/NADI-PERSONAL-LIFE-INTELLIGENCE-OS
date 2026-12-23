<?php

namespace App\Modules\Timeline;

final class RecordLifeEvent
{
    public function handle(LifeEventOccurred $event): void
    {
        LifeEvent::createFor($event->record->user, [
            'node_id' => $event->record->id, 'kind' => $event->kind,
            'title' => (string) str($event->title)->limit(250), 'meta' => $event->meta ?: null,
            'occurred_at' => $event->at ?? now(),
        ]);
    }
}
