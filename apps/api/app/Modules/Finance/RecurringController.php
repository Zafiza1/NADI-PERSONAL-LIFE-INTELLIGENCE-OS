<?php

namespace App\Modules\Finance;

use App\Shared\ApiController;
use Illuminate\Http\Request;

class RecurringController extends ApiController
{
    public function __construct(private RecurringService $recurring) {}

    public function index()
    {
        return $this->ok($this->recurring->list($this->user()));
    }

    public function store(RecurringTransactionRequest $request)
    {
        return $this->created($this->recurring->save($this->user(), null, $request->validated()));
    }

    public function update(RecurringTransactionRequest $request, RecurringTransaction $recurring)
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
        return $this->created($this->recurring->record($this->user(), $recurring, $request->validate([
            'occurrence' => ['required', 'date_format:Y-m-d'],
            'date' => ['required', 'date_format:Y-m-d'],
            'amount_minor' => ['integer', 'min:1', 'max:9000000000000'],
            'to_amount_minor' => ['integer', 'min:1', 'max:9000000000000'],
        ])));
    }

    public function skip(Request $request, RecurringTransaction $recurring)
    {
        return $this->ok($this->recurring->skip($recurring, $request->validate(['occurrence' => ['required', 'date_format:Y-m-d']])['occurrence']));
    }
}
