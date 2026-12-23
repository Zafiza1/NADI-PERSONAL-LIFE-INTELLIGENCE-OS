<?php

namespace App\Modules\Timeline;

use App\Shared\ApiController;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class TimelineController extends ApiController
{
    public function index(Request $request)
    {
        $f = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'type' => ['nullable', 'string', 'max:20'],
        ]);
        $tz = $this->user()->settings->timezone;

        return $this->page(LifeEvent::ownedBy($this->user())->with('node')
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('occurred_at', '>=', CarbonImmutable::parse($d, $tz)->utc()))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('occurred_at', '<', CarbonImmutable::parse($d, $tz)->addDay()->utc()))
            ->when($f['type'] ?? null, fn ($q, $t) => $q->whereHas('node', fn ($q) => $q->where('type', $t)))
            ->latest('occurred_at')->latest('id')->paginate($this->perPage($request)));
    }
}
