<?php

namespace App\Modules\Identity;

use App\AI\AiGateway;
use App\Shared\ApiController;
use App\Shared\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SettingsController extends ApiController
{
    public function __construct(private AccountService $accounts) {}

    public function show(AiGateway $ai)
    {
        return $this->ok($this->user()->settings, ['ai_providers' => $ai->describe()]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'locale' => ['sometimes', Rule::in(['id-ID', 'en-US'])],
            'timezone' => ['sometimes', 'timezone:all'],
            'currency' => ['sometimes', Rule::in(array_keys(config('money.exponents')))],
            'theme' => ['sometimes', Rule::in(['dark', 'light', 'system'])],
            'daily_capacity_minutes' => ['sometimes', 'integer', 'between:30,1440'],
            'ai_provider' => ['sometimes', Rule::in(['off', 'ollama', 'external'])],
            'ai_external_consent' => ['sometimes', 'boolean'],
            'reminder_time' => ['sometimes', 'nullable', 'date_format:H:i'],
            'event_lead_minutes' => ['sometimes', 'nullable', 'integer', 'between:1,1440'],
            'push_details' => ['sometimes', 'boolean'],
            'onboarded' => ['sometimes', 'accepted'],
        ]);
        $settings = $this->user()->settings;
        if ($data['onboarded'] ?? false) {
            $data['onboarded_at'] = now();
        }
        unset($data['onboarded']);
        $settings->fill($data);
        if ($settings->ai_provider === 'external' && ! $settings->ai_external_consent) {
            throw ValidationException::withMessages([
                'ai_external_consent' => 'Penyedia eksternal menerima data pribadi Anda. Persetujuan diperlukan.',
            ]);
        }
        if ($settings->isDirty(['ai_provider', 'ai_external_consent'])) {
            Audit::log($this->user()->id, 'settings.ai_changed', meta: $settings->only(['ai_provider', 'ai_external_consent']));
        }
        $settings->save();

        return $this->ok($settings->refresh());
    }

    public function export()
    {
        return response()->json($this->accounts->export($this->user()), 200,
            ['Content-Disposition' => 'attachment; filename="nadi-export-'.now()->format('Y-m-d').'.json"'],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function destroyAccount(Request $request)
    {
        $request->validate(['password' => ['required', 'current_password:web']]);
        $user = $this->user();
        auth('web')->logout();
        $request->session()->invalidate();
        $this->accounts->delete($user);

        return $this->noContent();
    }
}
