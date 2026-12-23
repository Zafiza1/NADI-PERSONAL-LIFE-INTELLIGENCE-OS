<?php

use App\Modules\Identity\User;
use App\Modules\Notifications\PushSubscription;
use App\Modules\Notifications\ReminderService;
use App\Shared\Audit;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Minishlink\WebPush\VAPID;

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
    PushSubscription::ownedBy($user)->delete();
    Audit::log($user->id, 'auth.password_reset_cli');
    $this->info('Kata sandi diganti. Semua sesi dikeluarkan.');
})->purpose('Ganti kata sandi pengguna dari server');

Artisan::command('nadi:push-keys', function () {
    $keys = VAPID::createVapidKeys();
    $this->line("VAPID_PUBLIC_KEY={$keys['publicKey']}\nVAPID_PRIVATE_KEY={$keys['privateKey']}");
})->purpose('Buat pasangan kunci untuk notifikasi');

Artisan::command('nadi:remind', fn (ReminderService $reminders) => $reminders->run())->purpose('Kirim pengingat yang sudah waktunya');

Schedule::command('nadi:remind')->everyMinute()->withoutOverlapping(5);
