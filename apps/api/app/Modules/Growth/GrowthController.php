<?php

namespace App\Modules\Growth;

use App\Shared\ApiController;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GrowthController extends ApiController
{
    public function __construct(private HabitService $habits) {}

    public function habits(Request $request)
    {
        return $this->ok($this->habits->list($this->user(), $request->boolean('archived')));
    }

    public function storeHabit(Request $request)
    {
        $habit = Habit::createFor($this->user(), $request->validate($this->habitRules()));

        return $this->created($this->habits->list($this->user())->firstWhere('id', $habit->id));
    }

    public function updateHabit(Request $request, Habit $habit)
    {
        $data = $request->validate($this->partial($this->habitRules()) + ['archived' => ['sometimes', 'boolean']]);
        if (array_key_exists('archived', $data)) {
            $data['archived_at'] = $data['archived'] ? now() : null;
            unset($data['archived']);
        }
        $habit->update($data);

        return $this->ok($this->habits->list($this->user(), $habit->archived_at !== null)->firstWhere('id', $habit->id));
    }

    public function destroyHabit(Habit $habit)
    {
        $habit->delete();

        return $this->noContent();
    }

    public function logHabit(Request $request, Habit $habit)
    {
        $today = $this->user()->today();
        $data = $request->validate([
            'done' => ['required', 'boolean'],
            'date' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:'.$today->toDateString(), 'after:'.$today->subDays(31)->toDateString()],
        ]);
        $this->habits->setDone($habit, $data['date'] ?? $today->toDateString(), $data['done']);

        return $this->ok($this->habits->list($this->user())->firstWhere('id', $habit->id));
    }

    public function routines()
    {
        return $this->ok(Routine::ownedBy($this->user())->orderBy('created_at')->get());
    }

    public function storeRoutine(Request $request)
    {
        return $this->created(Routine::createFor($this->user(), $request->validate($this->routineRules())));
    }

    public function updateRoutine(Request $request, Routine $routine)
    {
        $routine->update($request->validate($this->partial($this->routineRules())));

        return $this->ok($routine);
    }

    public function destroyRoutine(Routine $routine)
    {
        $routine->delete();

        return $this->noContent();
    }

    public function skills()
    {
        return $this->ok(Skill::ownedBy($this->user())->with('goal:id,name')->orderBy('created_at')->get());
    }

    public function storeSkill(Request $request)
    {
        return $this->created(Skill::createFor($this->user(), $request->validate($this->skillRules())));
    }

    public function updateSkill(Request $request, Skill $skill)
    {
        $skill->update($request->validate($this->partial($this->skillRules())));

        return $this->ok($skill);
    }

    public function destroySkill(Skill $skill)
    {
        $skill->delete();

        return $this->noContent();
    }

    private function routineRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'time_of_day' => [Rule::in(['morning', 'afternoon', 'evening', 'anytime'])],
        ];
    }

    private function habitRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'weekdays' => ['required', 'array', 'min:1', 'max:7'],
            'weekdays.*' => ['integer', 'between:1,7', 'distinct'],
            'routine_id' => ['nullable', 'uuid', Rule::exists('routines', 'id')->where('user_id', $this->user()->id)],
        ];
    }

    private function skillRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'level' => ['integer', 'between:1,10'], 'target_level' => ['integer', 'between:1,10'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'goal_id' => ['nullable', 'uuid', Rule::exists('goals', 'id')->where('user_id', $this->user()->id)],
        ];
    }

    private function partial(array $rules): array
    {
        return array_map(fn ($r) => ['sometimes', ...$r], $rules);
    }
}
