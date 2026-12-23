<?php

namespace App\Modules\Finance;

use App\Shared\ApiController;
use Illuminate\Http\Request;

class RecurringController extends ApiController
{
    public function __construct(private RecurringService $recurring) {}

    public function index()
    {
        return $this->ok($this->recurring->query($this->user())->get());
    }

    public function store(RecurringRequest $request)
    {
        return $this->created($this->recurring->save($this->user(), null, $request->validated()));
    }

    public function update(RecurringRequest $request, RecurringTransaction $recurring)
    {
        return $this->ok($this->recurring->save($this->user(), $recurring, $request->validated()));
    }

    public function destroy(RecurringTransaction $recurring)
    {
        $recurring->delete();

        return $this->noContent();
    }

    public function record(Request $request, RecurringTransaction $recurring)
    {
        $data = $request->validate([
            'due_date' => ['required', 'date_format:Y-m-d'],
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'amount_minor' => ['sometimes', 'integer', 'min:1', 'max:9000000000000'],
        ]);

        return $this->created($this->recurring->record($this->user(), $recurring, $data['due_date'], collect($data)->except('due_date')->all()));
    }

    public function skip(Request $request, RecurringTransaction $recurring)
    {
        return $this->ok($this->recurring->skip($recurring, $request->validate(['due_date' => ['required', 'date_format:Y-m-d']])['due_date']));
    }
}
