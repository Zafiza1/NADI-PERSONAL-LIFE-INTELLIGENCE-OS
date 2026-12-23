<?php

namespace App\Modules\Timeline;

use App\Shared\OwnedModel;
use DateTimeInterface;
use Illuminate\Foundation\Events\Dispatchable;

/** Raised by modules when something worth remembering happens. The timeline is one listener among possible others. */
final class LifeEventOccurred
{
    use Dispatchable;

    public function __construct(
        public readonly OwnedModel $record,
        public readonly string $kind,
        public readonly string $title,
        public readonly array $meta = [],
        public readonly ?DateTimeInterface $at = null,
    ) {}
}
