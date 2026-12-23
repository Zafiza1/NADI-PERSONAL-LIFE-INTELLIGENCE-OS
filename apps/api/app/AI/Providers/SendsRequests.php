<?php

namespace App\AI\Providers;

use App\AI\AiUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

trait SendsRequests
{
    private function send(string $url, array $body, ?string $token = null): array
    {
        try {
            $response = Http::timeout(config('nadi.ai.timeout'))->connectTimeout(5)->acceptJson()
                ->when($token, fn (PendingRequest $r) => $r->withToken($token))->post($url, $body);
        } catch (ConnectionException) {
            throw new AiUnavailable("Tidak dapat terhubung ke {$this->name()}.");
        }
        if ($response->failed()) {
            // Status only: provider error bodies may echo the user's private text.
            Log::warning('AI provider error', ['provider' => $this->name(), 'status' => $response->status()]);
            throw new AiUnavailable("{$this->name()} menolak permintaan (HTTP {$response->status()}).");
        }

        return $response->json() ?? throw new AiUnavailable("Jawaban {$this->name()} tidak dapat dibaca.");
    }

    private function functions(array $tools): array
    {
        return array_map(fn ($t) => ['type' => 'function', 'function' => $t], $tools);
    }
}
