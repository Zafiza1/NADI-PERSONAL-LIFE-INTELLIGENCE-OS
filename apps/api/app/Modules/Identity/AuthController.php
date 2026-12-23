<?php

namespace App\Modules\Identity;

use App\Modules\Notifications\PushSubscription;
use App\Shared\ApiController;
use App\Shared\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends ApiController
{
    public function __construct(private AccountService $accounts) {}

    public function status()
    {
        return $this->ok(['registration_open' => $this->accounts->registrationOpen()]);
    }

    public function register(Request $request)
    {
        abort_unless($this->accounts->registrationOpen(), 403, 'Pendaftaran ditutup pada instalasi ini.');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'confirmed', Password::min(10)],
        ]);
        $user = $this->accounts->register($data);
        Auth::login($user);
        $request->session()->regenerate();

        return $this->created($this->profile($user));
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        if (! Auth::attempt($data, remember: true)) {
            Audit::log(null, 'auth.failed');
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi salah.']);
        }
        $request->session()->regenerate();
        Audit::log(Auth::id(), 'auth.login');

        return $this->ok($this->profile(Auth::user()));
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->noContent();
    }

    public function me()
    {
        return $this->ok($this->profile($this->user()));
    }

    public function updateProfile(Request $request)
    {
        $user = $this->user();
        $user->update($request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => ['sometimes', 'required', 'email', 'max:255', 'unique:users,email,'.$user->id],
        ]));

        return $this->ok($this->profile($user));
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'confirmed', Password::min(10)],
        ]);
        $user = $this->user();
        $user->update(['password' => $data['password']]);
        // Sign out every other device.
        DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        // This device registers itself again right after.
        PushSubscription::ownedBy($user)->delete();
        $user->setRememberToken(str()->random(60));
        $user->save();
        Audit::log($user->id, 'auth.password_changed');

        return $this->noContent();
    }

    private function profile(User $user): array
    {
        return $user->only(['id', 'name', 'email', 'created_at'])
            + ['settings' => $user->settings()->first(), 'currencies' => config('money.exponents')];
    }
}
