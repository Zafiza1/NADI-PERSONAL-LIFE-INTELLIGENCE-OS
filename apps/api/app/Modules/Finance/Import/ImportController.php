<?php

namespace App\Modules\Finance\Import;

use App\Modules\Finance\Account;
use App\Shared\ApiController;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ImportController extends ApiController
{
    public function __construct(private ImportService $imports) {}

    public function preview(Request $request)
    {
        $data = $request->validate($this->rules());

        return $this->ok($this->imports->preview($this->user(), $this->account($data), $data['content'], $data['columns'] ?? null));
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules() + [
            'rows' => ['required', 'array', 'min:1', 'max:'.ImportService::MAX_ROWS],
            'rows.*.ref' => ['required', 'string', 'size:40', 'distinct'],
            'rows.*.category_id' => ['nullable', 'uuid'], 'rows.*.transfer_account_id' => ['nullable', 'uuid'],
        ]);

        return $this->created($this->imports->import($this->user(), $this->account($data), $data['content'], $data['columns'] ?? null, $data['rows']));
    }

    private function account(array $data): Account
    {
        return Account::ownedBy($this->user())->findOrFail($data['account_id']);
    }

    private function rules(): array
    {
        return [
            'account_id' => ['required', 'uuid', Rule::exists('financial_accounts', 'id')->where('user_id', $this->user()->id)->whereNull('archived_at')],
            'content' => ['required', 'string', 'max:1000000'],
            'columns' => ['nullable', 'array:'.implode(',', StatementParser::COLUMNS)],
            'columns.*' => ['nullable', 'integer', 'between:0,60'],
        ];
    }
}
