<?php

namespace App\Providers;

use App\Models\User;
use App\Sms\AfricasTalkingSmsSender;
use App\Sms\LogSmsSender;
use App\Sms\SmsSender;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SmsSender::class, function () {
            return match (config('services.sms.driver')) {
                'africastalking' => new AfricasTalkingSmsSender(config('services.africastalking')),
                default => new LogSmsSender,
            };
        });
    }

    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // At the venue every phone on the hall Wi-Fi shares one IP address, so limits are per browser session,
        // with a per-IP ceiling high enough for a full room.
        RateLimiter::for('team-join', fn (Request $r) => [
            Limit::perMinute(10)->by('join:s:'.$r->session()->getId()),
            Limit::perMinute(300)->by('join:ip:'.$r->ip()),
        ]);
        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(10)->by('login:'.strtolower((string) $r->input('email')).'|'.$r->ip()),
            Limit::perMinute(100)->by('login:ip:'.$r->ip()),
        ]);
        RateLimiter::for('team-device', fn (Request $r) => [
            Limit::perMinute(120)->by('team:s:'.$r->session()->getId()),
            Limit::perMinute(6000)->by('team:ip:'.$r->ip()),
        ]);

        Gate::define('organise', fn (User $u) => $u->isOrganiser());
        Gate::define('see-names', fn (User $u) => $u->canSeeNames());
        Gate::define('judge', fn (User $u) => in_array($u->role, ['judge', 'organiser', 'safeguarding_lead'], true));
        Gate::define('mentor', fn (User $u) => in_array($u->role, ['mentor', 'organiser', 'safeguarding_lead'], true));
    }
}
