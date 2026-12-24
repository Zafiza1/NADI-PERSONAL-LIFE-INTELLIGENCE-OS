<?php

namespace App\Modules\Notifications;

use App\Shared\OwnedModel;

class PushSubscription extends OwnedModel
{
    /** Push services of the major browsers. The server posts to these addresses, so nothing else is accepted. */
    private const HOSTS = '/^(fcm\.googleapis\.com|([a-z0-9-]+\.)*push\.services\.mozilla\.com|([a-z0-9-]+\.)*push\.apple\.com|([a-z0-9-]+\.)*notify\.windows\.com)$/';

    protected $hidden = ['user_id', 'endpoint', 'endpoint_hash', 'p256dh', 'auth', 'updated_at'];

    protected $casts = ['p256dh' => 'encrypted', 'auth' => 'encrypted'];

    public static function allows(string $endpoint): bool
    {
        $url = parse_url($endpoint);

        return is_array($url) && ($url['scheme'] ?? '') === 'https' && ! isset($url['user'], $url['pass'])
            && in_array($url['port'] ?? 443, [443], true) && preg_match(self::HOSTS, strtolower($url['host'] ?? '')) === 1;
    }
}
