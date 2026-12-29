<?php

namespace App\Providers;

use App\Health\EventChecks;
use App\Http\Middleware\StartSession as QuietStartSession;
use App\Models\BonusEntry;
use App\Models\DeckAnswer;
use App\Models\Event;
use App\Models\FeedbackResponse;
use App\Models\IdeaCard;
use App\Models\OutboundMessage;
use App\Models\Remix;
use App\Models\User;
use App\Sms\AfricasTalkingSmsSender;
use App\Sms\LogSmsSender;
use App\Sms\SmsSender;
use App\Support\Alerts;
use App\Support\OrgProfile;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Laravel\Passkeys\Passkeys;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Passkeys::ignoreRoutes(); // ours: routes/web.php, with the staff rules around them

        // Wherever Laravel's own is named, so its place in the order stays the same.
        $this->app->singleton(StartSession::class, fn ($app) => new QuietStartSession($app->make(SessionManager::class), fn () => $app->make(CacheFactory::class)));

        $this->app->bind(SmsSender::class, function () {
            return match (config('services.sms.driver')) {
                'africastalking' => new AfricasTalkingSmsSender(config('services.africastalking')),
                default => new LogSmsSender,
            };
        });
    }

    public function boot(): void
    {
        // System health: GenAlpha's own checks beside the kit's (/admin/health, okjt:health).
        EventChecks::register();

        Vite::prefetch(concurrency: 3);
        // In the organisation's name (DECISIONS 122): its sender name and reply-to, and its event's name.
        VerifyEmail::toMailUsing(fn ($user, string $url) => tap(new MailMessage, function (MailMessage $m) {
            $m->from((string) config('mail.from.address'), OrgProfile::mailName());
            if ($reply = OrgProfile::replyTo()) {
                $m->replyTo($reply);
            }
        })
            ->subject('Confirm your email for the '.rescue(fn () => Event::current()->setting('name'), 'Hatua', false).' staff toolkit')
            ->greeting('Hello '.$user->name)
            ->line('Press the button to confirm this is your email address. Then set up two-step sign-in, and the toolkit opens.')
            ->action('Confirm my email', $url)
            ->line('The link works for 60 minutes, and only while you are signed in. If you did not just sign in, ignore this email and tell an organiser.'));
        $this->registerAlerts();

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
        // Its own key: a plain throttle:10,1 shares one counter per user with the bell's polling.
        RateLimiter::for('staff-notice', fn (Request $r) => Limit::perMinute(10)->by('notice:'.$r->user()?->id));
        // Consent forms (DECISIONS 109): per browser, so several kiosks and volunteers on the hall Wi-Fi are not
        // counted together; a per-IP ceiling for a full door. The desk route has its own counter per organiser.
        RateLimiter::for('consent-form', fn (Request $r) => [
            Limit::perMinute(10)->by('consent:s:'.$r->session()->getId()),
            Limit::perMinute(300)->by('consent:ip:'.$r->ip()),
        ]);
        RateLimiter::for('school-consent', fn (Request $r) => Limit::perMinute(30)->by('school:'.$r->user()?->id));
        RateLimiter::for('team-device', fn (Request $r) => [
            Limit::perMinute(120)->by('team:s:'.$r->session()->getId()),
            Limit::perMinute(6000)->by('team:ip:'.$r->ip()),
        ]);

        Gate::define('organise', fn (User $u) => $u->isOrganiser());
        Gate::define('see-names', fn (User $u) => $u->canSeeNames());
        // This site itself, and with it every organisation on it (DECISIONS 134).
        Gate::define('run-site', fn (User $u) => $u->runsSite());
        Gate::define('download-backups', fn (User $u) => $u->mayDownloadBackups());
        Gate::define('judge', fn (User $u) => in_array($u->role, ['judge', 'organiser', 'safeguarding_lead'], true));
        Gate::define('mentor', fn (User $u) => in_array($u->role, ['mentor', 'organiser', 'safeguarding_lead'], true));
    }

    /** Staff alerts raised by what happens in the room (roadmap v3, K1). */
    private function registerAlerts(): void
    {
        $flag = fn (string $what, callable $link) => function ($m) use ($what, $link) {
            if ($m->flags && ($m->wasRecentlyCreated || $m->wasChanged('flags'))) {
                Alerts::flagged($m, $what, $link($m));
            }
        };
        IdeaCard::saved($flag('an idea card', fn ($m) => "/admin/teams/{$m->team_id}/workspace"));
        DeckAnswer::saved($flag('a pitch-deck answer', fn ($m) => "/admin/teams/{$m->team_id}/workspace"));
        BonusEntry::saved($flag('a bonus answer', fn () => '/admin/live'));
        Remix::saved($flag('a remix', fn () => '/admin/live'));
        FeedbackResponse::saved($flag('a feedback comment', fn () => '/admin/results'));

        FeedbackResponse::created(function (FeedbackResponse $r) {
            if ($r->comment_status === 'pending') {
                Alerts::raise('feedback', 'feedback:'.now()->format('YmdH'), 'Feedback comments to approve',
                    'A new comment is waiting on Judging results. Only approved comments reach the hand-over.', '/admin/results');
            }
        });

        OutboundMessage::saved(function (OutboundMessage $m) {
            if ($m->status === 'failed' && ($m->wasRecentlyCreated || $m->wasChanged('status'))) {
                Alerts::raise('sms', 'sms:'.now()->format('YmdH'), 'A message did not send',
                    'Check the Messages log and send it again if needed.', '/admin/messages');
            }
        });
    }
}
