<?php

namespace App\Shared;

use App\Modules\Identity\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

abstract class ApiController
{
    protected function user(): User
    {
        return request()->user();
    }

    protected function ok(mixed $data, array $meta = [], int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data] + ($meta ? ['meta' => $meta] : []), $status);
    }

    protected function created(mixed $data): JsonResponse
    {
        return $this->ok($data, status: 201);
    }

    protected function noContent(): JsonResponse
    {
        return response()->json(null, 204);
    }

    protected function page(LengthAwarePaginator $page): JsonResponse
    {
        return $this->ok($page->items(), [
            'page' => $page->currentPage(), 'per_page' => $page->perPage(),
            'total' => $page->total(), 'last_page' => $page->lastPage(),
        ]);
    }

    protected function perPage(Request $request, int $default = 50): int
    {
        return max(1, min(100, $request->integer('per_page', $default)));
    }
}
