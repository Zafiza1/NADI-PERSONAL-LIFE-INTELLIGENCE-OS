<?php

namespace App\Modules\LifeGraph;

use App\Shared\ApiController;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LifeGraphController extends ApiController
{
    public function __construct(private LifeGraph $graph) {}

    public function search(Request $request)
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);

        return $this->ok($this->graph->search($this->user(), $data['q']));
    }

    public function context(LifeNode $node)
    {
        return $this->ok($this->graph->context($node), ['node' => $node]);
    }

    public function store(Request $request)
    {
        $owned = Rule::exists('life_nodes', 'id')->where('user_id', $this->user()->id);
        $data = $request->validate([
            'from_id' => ['required', 'uuid', $owned],
            'to_id' => ['required', 'uuid', 'different:from_id', $owned],
            'kind' => ['sometimes', Rule::in(['related', 'supports', 'blocks', 'inspired_by'])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $existing = LifeRelationship::ownedBy($this->user())->where(fn ($q) => $q
            ->where(['from_id' => $data['from_id'], 'to_id' => $data['to_id']])
            ->orWhere(fn ($q) => $q->where(['from_id' => $data['to_id'], 'to_id' => $data['from_id']])))->first();

        return $this->created($existing ?? LifeRelationship::createFor($this->user(), $data));
    }

    public function destroy(LifeRelationship $relationship)
    {
        $relationship->delete();

        return $this->noContent();
    }
}
