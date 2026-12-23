<?php

namespace App\Modules\Intelligence;

use App\Shared\ApiController;
use Illuminate\Http\Request;

class DashboardController extends ApiController
{
    public function __construct(private DashboardService $dashboard) {}

    public function show()
    {
        return $this->ok($this->dashboard->today($this->user()));
    }

    public function review(Request $request)
    {
        $f = $request->validate(['days' => ['nullable', 'integer', 'between:1,31']]);

        return $this->ok($this->dashboard->review($this->user(), (int) ($f['days'] ?? 1)));
    }
}
