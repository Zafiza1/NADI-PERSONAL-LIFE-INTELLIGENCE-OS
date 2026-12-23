<?php

namespace App\Modules\Notifications;

use App\Modules\Identity\User;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Http\Client\ClientInterface;
use Psr\Log\NullLogger;
use Throwable;

/** Encrypts and hands messages to the browsers' push services. Those see timing and size, not the text. */
final class PushSender
{
    public function __construct(private ?ClientInterface $http = null) {}

    public static function configured(): bool
    {
        return config('nadi.push.public_key') && config('nadi.push.private_key');
    }

    /**
     * @param  array{title: string, body: string, url: string, tag: string}  $message
     * @param  int  $ttl  seconds after which an undelivered message is worthless
     * @return bool false when nothing arrived and trying again could help
     */
    public function send(User $user, array $message, int $ttl, ?string $onlyTo = null): bool
    {
        $devices = PushSubscription::ownedBy($user)->when($onlyTo, fn ($q) => $q->whereKey($onlyTo))->get();
        $delivered = $retry = false;
        foreach ($devices as $device) {
            try {
                $report = $this->push()->sendOneNotification(
                    Subscription::create(['endpoint' => $device->endpoint, 'keys' => ['p256dh' => $device->p256dh, 'auth' => $device->auth], 'contentEncoding' => 'aes128gcm']),
                    json_encode($message, JSON_UNESCAPED_UNICODE), ['TTL' => $ttl, 'urgency' => 'high'],
                );
            } catch (Throwable $e) {
                Log::warning('push.failed', ['device' => $device->id, 'error' => $e::class]);
                $retry = true;

                continue;
            }
            if ($report->isSuccess()) {
                $delivered = true;
            } elseif ($report->isSubscriptionExpired()) {
                $device->delete(); // the browser withdrew it
            } else {
                Log::warning('push.rejected', ['device' => $device->id, 'status' => $report->getResponse()?->getStatusCode()]);
                $retry = true;
            }
        }

        return $delivered || ! $retry;
    }

    private function push(): WebPush
    {
        $http = $this->http ?? new Client(['timeout' => 10, 'connect_timeout' => 5, 'allow_redirects' => false]);
        $factory = new HttpFactory;

        return new WebPush(['VAPID' => [
            'subject' => config('nadi.push.subject'), 'publicKey' => config('nadi.push.public_key'), 'privateKey' => config('nadi.push.private_key'),
            // Without a logger the library raises a PHP notice about optional extensions, which Laravel makes fatal.
        ]], [], $http, $factory, $factory, logger: new NullLogger);
    }
}
