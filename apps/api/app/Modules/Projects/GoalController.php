<?php

namespace App\Modules\Projects;

use App\Shared\ApiController;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GoalController extends ApiController
{
    public function __construct(private ProjectService $service) {}

    public function areas()
    {
        return $this->ok(LifeArea::ownedBy($this->user())->orderBy('position')->get());
    }

    public function index(Request $request)
    {
        $f = $request->validate(['status' => ['nullable', Rule::in(['active', 'paused', 'achieved', 'dropped'])]]);

        return $this->ok($this->service->goals($this->user(), $f['status'] ?? null));
    }

    public function store(GoalRequest $request)
    {
        return $this->created($this->one($this->service->saveGoal($this->user(), null, $request->validated())));
    }

    public function show(Goal $goal)
    {
        return $this->ok($this->one($goal));
    }

    public function update(GoalRequest $request, Goal $goal)
    {
        return $this->ok($this->one($this->service->saveGoal($this->user(), $goal, $request->validated())));
    }

    public function destroy(Goal $goal)
    {
        $goal->delete();

        return $this->noContent();
    }

    private function one(Goal $goal): array
    {
        return $this->service->goals($this->user(), id: $goal->id)->first();
    }
}
