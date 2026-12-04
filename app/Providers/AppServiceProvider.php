<?php

namespace App\Providers;

use App\Models\User;
use App\Sms\AfricasTalkingSmsSender;
use App\Sms\LogSmsSender;
use App\Sms\SmsSender;
use Illuminate\Support\Facades\Gate;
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

        Gate::define('organise', fn (User $u) => $u->isOrganiser());
        Gate::define('see-names', fn (User $u) => $u->canSeeNames());
        Gate::define('judge', fn (User $u) => in_array($u->role, ['judge', 'organiser', 'safeguarding_lead'], true));
        Gate::define('mentor', fn (User $u) => in_array($u->role, ['mentor', 'organiser', 'safeguarding_lead'], true));
    }
}
