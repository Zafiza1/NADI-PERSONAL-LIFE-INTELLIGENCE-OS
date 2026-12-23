<?php

namespace App\Modules\Simulation;

use App\Shared\ApiController;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ImpactController extends ApiController
{
    public function __construct(private ScheduleAnalyzer $schedule, private ImpactEngine $engine) {}

    public function overview()
    {
        $user = $this->user();
        $today = $user->today();

        return $this->ok([
            'conflicts' => $this->schedule->conflicts($user, $today, $today->addDays(14)),
            'workload' => $this->schedule->workload($user, $today, 14),
            'deadlines' => $this->schedule->deadlines($user, 14),
        ]);
    }

    public function scenarios()
    {
        return $this->ok(Scenario::ownedBy($this->user())->latest()->limit(50)->get());
    }

    /** Calculates, and stores the snapshot only when asked to. */
    public function simulate(Request $request)
    {
        $kind = $request->validate(['kind' => ['required', Rule::in(['new_project', 'purchase'])], 'save' => ['sometimes', 'boolean']])['kind'];
        $a = $request->validate($kind === 'new_project' ? [
            'name' => ['required', 'string', 'max:200'],
            'hours_per_week' => ['required', 'integer', 'between:1,80'],
            'weeks' => ['required', 'integer', 'between:1,20'],
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->user()->today()->toDateString()],
            'delay_weeks' => ['required', 'integer', 'between:0,6'],
            'value_minor' => ['nullable', 'integer', 'min:1', 'max:9000000000000'],
        ] : [
            'name' => ['required', 'string', 'max:200'],
            'amount_minor' => ['required', 'integer', 'min:1', 'max:9000000000000'],
            'category_id' => ['nullable', 'uuid', Rule::exists('financial_categories', 'id')->where('user_id', $this->user()->id)->where('kind', 'expense')],
        ]);
        $result = $kind === 'new_project' ? $this->engine->newProject($this->user(), $a) : $this->engine->purchase($this->user(), $a);
        $saved = $request->boolean('save')
            ? Scenario::createFor($this->user(), ['name' => $a['name'], 'kind' => $kind, 'assumptions' => $a, 'result' => $result]) : null;

        return $this->ok($result, ['scenario_id' => $saved?->id]);
    }

    public function destroy(Scenario $scenario)
    {
        $scenario->delete();

        return $this->noContent();
    }
}
