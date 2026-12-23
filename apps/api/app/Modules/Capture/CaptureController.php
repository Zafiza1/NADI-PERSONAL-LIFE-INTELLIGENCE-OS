<?php

namespace App\Modules\Capture;

use App\Shared\ApiController;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CaptureController extends ApiController
{
    public function __construct(private CaptureService $captures) {}

    public function index(Request $request)
    {
        $f = $request->validate(['status' => ['nullable', Rule::in(['open', 'processed', 'dismissed'])]]);

        return $this->page(Capture::ownedBy($this->user())->with('proposals')
            ->when($f['status'] ?? null, fn ($q, $s) => $s === 'open' ? $q->whereIn('status', ['inbox', 'proposed']) : $q->where('status', $s))
            ->latest('captured_at')->paginate($this->perPage($request, 30)));
    }

    public function store(CaptureRequest $request)
    {
        return $this->created($this->captures->create($this->user(), $request->validated()));
    }

    public function show(Capture $capture)
    {
        return $this->ok($capture->load('proposals'));
    }

    public function interpret(Capture $capture)
    {
        abort_if($capture->status === 'processed', 409, 'Tangkapan ini sudah diproses.');

        return $this->ok($this->captures->interpret($capture));
    }

    public function dismiss(Capture $capture)
    {
        abort_if($capture->status === 'processed', 409, 'Tangkapan ini sudah diproses.');
        $this->captures->dismiss($capture);

        return $this->noContent();
    }

    public function destroy(Capture $capture)
    {
        $capture->delete();

        return $this->noContent();
    }
}
