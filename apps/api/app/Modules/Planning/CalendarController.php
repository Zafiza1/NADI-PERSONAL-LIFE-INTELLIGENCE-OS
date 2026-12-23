<?php

namespace App\Modules\Planning;

use App\Modules\Simulation\ScheduleAnalyzer;
use App\Shared\ApiController;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CalendarController extends ApiController
{
    public function __construct(private ScheduleAnalyzer $analyzer) {}

    public function index(Request $request)
    {
        $f = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $tz = $this->user()->settings->timezone;
        $from = CarbonImmutable::parse($f['from'], $tz);
        $to = CarbonImmutable::parse($f['to'], $tz)->addDay();
        abort_if($from->diffInDays($to) > 100, 422, 'Rentang maksimal 100 hari.');

        return $this->ok(CalendarEvent::between($this->user(), $from, $to)->get());
    }

    public function store(CalendarEventRequest $request)
    {
        return $this->saved(new CalendarEvent, $request->validated(), 201);
    }

    public function show(CalendarEvent $event)
    {
        return $this->ok($event);
    }

    public function update(CalendarEventRequest $request, CalendarEvent $event)
    {
        return $this->saved($event, $request->validated(), 200);
    }

    public function destroy(CalendarEvent $event)
    {
        $event->delete();

        return $this->noContent();
    }

    /** Saving never blocks on a clash; the response names the clashing events so the user can decide. */
    private function saved(CalendarEvent $event, array $data, int $status)
    {
        foreach (['starts_at', 'ends_at'] as $k) {
            if (isset($data[$k])) {
                $data[$k] = CarbonImmutable::parse($data[$k], $this->user()->settings->timezone)->utc();
            }
        }
        $event->fill($data);
        if ($event->ends_at <= $event->starts_at) {
            throw ValidationException::withMessages(['ends_at' => 'Waktu selesai harus setelah waktu mulai.']);
        }
        $event->user_id ??= $this->user()->id;
        $event->save();

        return $this->ok($event->refresh(), ['conflicts' => $this->analyzer->clashesWith($event)], $status);
    }
}
