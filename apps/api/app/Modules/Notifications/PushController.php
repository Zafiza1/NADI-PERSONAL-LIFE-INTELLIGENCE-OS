<?php

namespace App\Modules\Notifications;

use App\Shared\ApiController;
use Illuminate\Http\Request;

class PushController extends ApiController
{
    public function index()
    {
        return $this->ok(PushSubscription::ownedBy($this->user())->latest()->get(), [
            'public_key' => PushSender::configured() ? config('nadi.push.public_key') : null, 'scheduler_running' => ReminderService::isRunning(),
        ]);
    }

    /** Registers this browser, or refreshes it. A browser belongs to whoever enabled it last. */
    public function store(Request $request)
    {
        abort_unless(PushSender::configured(), 409, 'Notifikasi belum dikonfigurasi di server.');
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:1000', fn ($a, $v, $fail) => PushSubscription::allows((string) $v) || $fail('Layanan notifikasi browser ini tidak dikenal.')],
            'keys.p256dh' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{87}=?$/'],
            'keys.auth' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{22}={0,2}$/'],
            'label' => ['required', 'string', 'max:80'],
        ]);
        $hash = hash('sha256', $data['endpoint']);
        $device = PushSubscription::firstOrNew(['endpoint_hash' => $hash]);
        $device->fill(['endpoint' => $data['endpoint'], 'label' => $data['label'], ...$data['keys']]);
        $device->user_id = $this->user()->id;
        $device->save();

        return $this->created($device->refresh());
    }

    public function destroy(PushSubscription $subscription)
    {
        $subscription->delete();

        return $this->noContent();
    }

    public function test(PushSubscription $subscription, PushSender $push)
    {
        abort_unless(PushSender::configured(), 409, 'Notifikasi belum dikonfigurasi di server.');
        $sent = $push->send($this->user(), ['title' => 'Notifikasi NADI aktif', 'body' => 'Pengingat akan muncul seperti ini.', 'url' => '/settings#notifications', 'tag' => 'test'], 300, $subscription->id);
        abort_unless($sent && $subscription->fresh(), 502, 'Layanan notifikasi menolak pesan. Matikan lalu nyalakan lagi notifikasi di perangkat ini.');

        return $this->noContent();
    }
}
