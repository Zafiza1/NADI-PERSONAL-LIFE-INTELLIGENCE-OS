<?php

namespace App\AI;

use App\AI\Providers\AiProvider;
use App\AI\Providers\ExternalProvider;
use App\AI\Providers\OllamaProvider;
use App\Modules\Identity\User;

/** Chooses the provider the user selected, and refuses external ones without recorded consent. */
final class AiGateway
{
    /** @var array<string, AiProvider> */
    private array $providers;

    public function __construct(OllamaProvider $ollama, ExternalProvider $external)
    {
        $this->providers = ['ollama' => $ollama, 'external' => $external];
    }

    public function for(User $user): AiProvider
    {
        $settings = $user->settings;
        $provider = $this->providers[$settings->ai_provider] ?? throw new AiUnavailable('AI belum diaktifkan. Pilih penyedia di Settings.');
        if ($settings->ai_provider === 'external' && ! $settings->ai_external_consent) {
            throw new AiUnavailable('Penyedia eksternal memerlukan persetujuan berbagi data.');
        }

        return $provider->isConfigured() ? $provider : throw new AiUnavailable("{$provider->name()} belum dikonfigurasi di server.");
    }

    /** For the settings screen: what exists, never any secret. */
    public function describe(): array
    {
        return array_map(fn (AiProvider $p) => ['name' => $p->name(), 'model' => $p->model(), 'configured' => $p->isConfigured()], $this->providers);
    }
}
