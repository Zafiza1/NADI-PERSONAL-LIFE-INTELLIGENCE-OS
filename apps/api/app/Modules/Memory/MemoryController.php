<?php

namespace App\Modules\Memory;

use App\Shared\ApiController;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MemoryController extends ApiController
{
    public function __construct(private MemoryService $memories) {}

    public function index(Request $request)
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:200'], 'type' => ['nullable', Rule::in(Memory::TYPES)],
            'tag' => ['nullable', 'string', 'max:60'], 'favorite' => ['nullable', 'boolean'], 'archived' => ['nullable', 'boolean'],
            'project_id' => ['nullable', 'uuid'], 'goal_id' => ['nullable', 'uuid'],
        ]);

        return $this->page($this->memories->query($this->user(), $f)->paginate($this->perPage($request, 30)));
    }

    public function store(MemoryRequest $request)
    {
        return $this->created($this->memories->create($this->user(), $request->validated()));
    }

    public function show(Memory $memory)
    {
        return $this->ok($memory->load(Memory::WITH));
    }

    public function update(MemoryRequest $request, Memory $memory)
    {
        return $this->ok($this->memories->update($memory, $request->validated()));
    }

    public function destroy(Memory $memory)
    {
        $memory->delete();

        return $this->noContent();
    }

    public function tags()
    {
        return $this->ok(Tag::ownedBy($this->user())->withCount('memories')->orderBy('name')->get());
    }
}
