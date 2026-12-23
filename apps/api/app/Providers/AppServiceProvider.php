<?php

namespace App\Providers;

use App\Modules\Timeline\LifeEventOccurred;
use App\Modules\Timeline\RecordLifeEvent;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());
        Event::listen(LifeEventOccurred::class, RecordLifeEvent::class);

        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(300)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('auth', fn (Request $r) => [
            Limit::perMinute(5)->by(mb_strtolower((string) $r->string('email')).'|'.$r->ip()), Limit::perMinute(20)->by($r->ip()),
        ]);
        RateLimiter::for('ai', fn (Request $r) => Limit::perMinute(15)->by($r->user()->id));
    }
}
