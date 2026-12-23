<?php

use App\Modules\Identity\User;
use App\Shared\Audit;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

// Self-hosted recovery path: whoever controls the server can restore access without mail delivery.
Artisan::command('nadi:reset-password {email}', function (string $email) {
    $user = User::where('email', $email)->first();
    if (! $user) {
        return $this->error('Pengguna tidak ditemukan.') ?? 1;
    }
    $password = (string) $this->secret('Kata sandi baru (minimal 10 karakter)');
    if (mb_strlen($password) < 10) {
        return $this->error('Kata sandi terlalu pendek.') ?? 1;
    }
    $user->update(['password' => $password]);
    DB::table('sessions')->where('user_id', $user->id)->delete();
    Audit::log($user->id, 'auth.password_reset_cli');
    $this->info('Kata sandi diganti. Semua sesi dikeluarkan.');
})->purpose('Ganti kata sandi pengguna dari server');
