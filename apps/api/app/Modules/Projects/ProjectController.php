<?php

namespace App\Modules\Projects;

use App\Shared\ApiController;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProjectController extends ApiController
{
    public function __construct(private ProjectService $projects) {}

    public function index(Request $request)
    {
        $f = $request->validate([
            'status' => ['nullable', Rule::in(['planned', 'active', 'on_hold', 'completed', 'cancelled'])],
            'goal_id' => ['nullable', 'uuid'], 'q' => ['nullable', 'string', 'max:100'],
        ]);

        return $this->page($this->projects->query($this->user())
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['goal_id'] ?? null, fn ($q, $g) => $q->where('goal_id', $g))
            ->when($f['q'] ?? null, fn ($q, $t) => $q->where('name', 'ilike', '%'.addcslashes($t, '%_\\').'%'))
            ->orderByRaw("array_position(array['active','planned','on_hold','completed','cancelled'], status::text)")
            ->orderByRaw('deadline asc nulls last')->latest()
            ->paginate($this->perPage($request))->through(fn ($p) => $this->projects->present($p)));
    }

    public function store(ProjectRequest $request)
    {
        return $this->created($this->projects->find($this->projects->create($this->user(), $request->validated())));
    }

    public function show(Project $project)
    {
        return $this->ok($this->projects->find($project));
    }

    public function update(ProjectRequest $request, Project $project)
    {
        return $this->ok($this->projects->find($this->projects->update($project, $request->validated())));
    }

    public function destroy(Project $project)
    {
        $this->projects->deleteProject($project);

        return $this->noContent();
    }

    public function storeMilestone(MilestoneRequest $request, Project $project)
    {
        return $this->created($this->projects->saveMilestone($project, null, $request->validated()));
    }

    public function updateMilestone(MilestoneRequest $request, Milestone $milestone)
    {
        $project = Project::ownedBy($this->user())->findOrFail($milestone->project_id);

        return $this->ok($this->projects->saveMilestone($project, $milestone, $request->validated()));
    }

    public function destroyMilestone(Milestone $milestone)
    {
        $milestone->delete();

        return $this->noContent();
    }
}
