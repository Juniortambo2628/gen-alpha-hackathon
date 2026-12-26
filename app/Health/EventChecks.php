<?php

namespace App\Health;

use App\Messaging\Messenger;
use App\Models\Event;
use App\Models\OutboundMessage;
use App\Models\Registration;
use App\Models\Team;
use App\Models\User;
use App\Services\BackupService;
use Illuminate\Support\Carbon;
use Okjt\Kit\Health\Check;
use Okjt\Kit\Health\Health;

/**
 * GenAlpha's own health checks, beside the kit's (DECISIONS 86). Numbers only, never a name:
 * the page is for organisers, who see codes.
 */
final class EventChecks
{
    public static function register(): void
    {
        Health::check('backups', [self::class, 'backups'], 'Nightly backup', 'Data');
        Health::check('deletion', [self::class, 'deletion'], 'Data deletion date', 'Data');
        Health::check('messages', [self::class, 'messages'], 'Messages to parents', 'Event');
        Health::check('consent_link', [self::class, 'consentLink'], 'Consent link on screen', 'Event');
        Health::check('wall', [self::class, 'wall'], 'Live wall', 'Event');
        Health::check('sample_data', [self::class, 'sampleData'], 'Sample data', 'Event');
        Health::check('staff_security', [self::class, 'staffSecurity'], 'Staff sign-in', 'Security');
        Health::check('google', [self::class, 'google'], 'Google sign-in', 'Security');
        Health::check('disk', [self::class, 'disk'], 'Disk space', 'System');

        $event = fn () => Event::current();
        Health::count('Teens registered', fn () => $event()->registrations()->where('role', 'teen')->where('status', '!=', 'withdrawn')->count());
        Health::count('Teens confirmed', fn () => $event()->registrations()->where('role', 'teen')->whereIn('status', ['confirmed', 'checked_in'])->count());
        Health::count('Checked in', fn () => $event()->registrations()->where('status', 'checked_in')->count());
        Health::count('Adults', fn () => $event()->registrations()->whereIn('role', Registration::ADULT_ROLES)->where('status', '!=', 'withdrawn')->count());
        Health::count('Teams', fn () => Team::query()->count());
        Health::count('Messages today', fn () => OutboundMessage::query()->where('created_at', '>=', today())->count());
    }

    public static function backups(): Check
    {
        if (! class_exists(\ZipArchive::class)) {
            return Check::error('The zip extension is missing: backups cannot be made');
        }
        $latest = app(BackupService::class)->list()[0] ?? null;
        if (! $latest) {
            return Check::warning('No backup yet. The first runs at 01:30, or press Back Up Now in Settings');
        }
        $at = Carbon::parse($latest['at']);

        if ($at->lt(now()->subHours(26))) {
            return Check::error('The last backup is from '.$at->diffForHumans().': the nightly backup is not running');
        }
        $offsite = config('okjt.backups.offsite.disk') ? (BackupService::status()['offsite']['ok'] ?? null) : null;
        if ($offsite === false) {
            return Check::error('Last backup '.$at->diffForHumans().', but its copy off this server failed');
        }

        return Check::ok('Last backup '.$at->diffForHumans().' ('.round($latest['size'] / 1024).' KB), '
            .($offsite ? 'with a copy off this server' : 'on this server only'));
    }

    public static function deletion(): Check
    {
        $date = Event::current()->setting('data_deletion_date');
        if (! $date) {
            return Check::error('No deletion date is set: personal data would be kept');
        }
        $at = Carbon::parse($date);

        if ($purged = Event::current()->purged_at) {
            return Check::ok('Personal data was deleted on '.$purged->format('j M Y'));
        }

        return $at->lt(today())
            ? Check::warning('The deletion date ('.$at->format('j M Y').') has passed: the nightly purge should have run')
            : Check::ok('Personal data is deleted on '.$at->format('j M Y'));
    }

    public static function messages(): Check
    {
        $failed = OutboundMessage::query()->where('status', 'failed')->where('created_at', '>=', now()->subDay())->count();
        $channel = Messenger::channel();
        $mailer = (string) config('mail.default');
        if ($failed) {
            return Check::error("{$failed} ".($failed === 1 ? 'message' : 'messages').' failed in the last day: see Messages');
        }
        if ($channel === 'email' && in_array($mailer, ['log', 'array'], true)) {
            return Check::warning('By email, but the mailer is "'.$mailer.'": parents get nothing');
        }
        $smsLive = config('services.sms.driver') === 'africastalking';
        if ($channel === 'sms' && ! $smsLive) {
            return Check::warning('By SMS, but SMS is in log mode: parents get nothing');
        }
        if (Messenger::smsBackup() && ! $smsLive) {
            return Check::warning('SMS backup is on, but SMS is in log mode: the backup sends nothing');
        }

        return Check::ok(match (true) {
            $channel === 'sms' => 'By SMS; none failed in the last day',
            Messenger::smsBackup() => 'By email, with an SMS backup for consent links; none failed in the last day',
            default => 'By email; none failed in the last day',
        });
    }

    public static function consentLink(): Check
    {
        return config('genalpha.show_consent_link')
            ? Check::warning('Shown on screen after sign-up (for testing). Turn off with SHOW_CONSENT_LINK_ON_SCREEN=false')
            : Check::ok('Only in the parent\'s email');
    }

    public static function wall(): Check
    {
        $token = (string) Event::current()->wall_token;

        return app()->environment('production') && (strlen($token) < 16 || str_contains($token, 'local'))
            ? Check::warning('The wall token is short or a sample: anyone could guess the wall address. Make a new link on Live wall')
            : Check::ok('It has a link of its own');
    }

    public static function sampleData(): Check
    {
        // The sample adults' emails are the plain marker; teens' and parents' names are encrypted.
        $samples = Registration::query()->where('email', 'like', 'sample.%@example.org')->count();

        if (! $samples) {
            return Check::ok('No sample data');
        }

        return app()->environment('production') && Carbon::parse(Event::current()->setting('date'))->subDays(2)->isPast()
            ? Check::error('Sample data is still in, two days or less before the event: clear it (EVENT_DAY step 2)')
            : Check::warning('Sample data is in. Clear it before the event (EVENT_DAY step 2)');
    }

    public static function staffSecurity(): Check
    {
        $off = array_keys(array_filter([
            'two-step sign-in' => ! config('genalpha.require_two_factor'),
            'email check' => ! config('genalpha.require_email_verification'),
        ]));
        if ($off) {
            $message = 'Not required: '.implode(' and ', $off);

            return app()->environment('production') ? Check::error($message) : Check::warning($message);
        }
        $without = User::query()->whereNull('disabled_at')->staffHere()->whereNull('two_factor_confirmed_at')
            ->whereDoesntHave('webAuthnCredentials')->count();

        return $without
            ? Check::warning("Required. {$without} staff ".($without === 1 ? 'login has' : 'logins have').' not set it up yet: see Staff accounts')
            : Check::ok('Email check and two-step sign-in required, and every staff login has set them up');
    }

    public static function google(): Check
    {
        return config('services.google.client_id') && config('services.google.client_secret')
            ? Check::ok('Set up: the button shows on the sign-in page')
            : Check::warning('Not set up: the button is hidden');
    }

    public static function disk(): Check
    {
        $free = @disk_free_space(storage_path());
        if ($free === false) {
            return Check::warning('Could not read the free space');
        }
        $gb = round($free / 1024 ** 3, 1);

        return $gb < 1 ? Check::error("Only {$gb} GB free") : ($gb < 5 ? Check::warning("{$gb} GB free") : Check::ok("{$gb} GB free"));
    }
}
