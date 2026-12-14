<?php

use App\Models\AuditLog;
use App\Models\BonusEntry;
use App\Models\CardVote;
use App\Models\ConsentGrant;
use App\Models\ConsentToken;
use App\Models\DeckAnswer;
use App\Models\DeclarationLine;
use App\Models\DeclarationVote;
use App\Models\Event;
use App\Models\FeedbackResponse;
use App\Models\Guardian;
use App\Models\ExpectedChild;
use App\Models\Household;
use App\Models\IdeaCard;
use App\Models\Kiosk;
use App\Models\OutboundMessage;
use App\Models\PeoplesChoiceVote;
use App\Models\Rating;
use App\Models\Registration;
use App\Models\Remix;
use App\Models\Score;
use App\Models\Team;
use App\Models\TeamDevice;
use App\Models\User;
use App\Services\BackupService;
use App\Services\TwoFactor;
use App\Support\Alerts;
use App\Support\Audit;
use App\Support\ContentSync;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

Artisan::command('genalpha:sync-content', function () {
    ContentSync::run();
    $this->info('Event settings and public copy synced.');
})->purpose('Copy config/event.php and database/content/site.php into the database');

/*
| Deletes personal data on or after the event's data-deletion date (9 February 2027, the date
| the public pages promise). Scheduled daily with --if-due, which does nothing before the date.
| By hand: --dry-run shows the counts; --force runs it early.
*/
Artisan::command('genalpha:purge-personal-data {--force : Run even before the deletion date} {--if-due : Exit quietly before the deletion date} {--dry-run}', function () {
    $date = Event::current()->setting('data_deletion_date');
    if (! $this->option('force') && now()->lt($date)) {
        if ($this->option('if-due')) {
            return 0;
        }
        $this->error("Not yet: personal data is kept until {$date}. Use --force to override.");

        return 1;
    }

    $counts = [
        'teen registrations' => Registration::query()->where('role', 'teen')->count(),
        'adult registrations' => Registration::query()->where('role', '!=', 'teen')->count(),
        'guardians' => Guardian::query()->count(),
        'family forms' => Household::query()->count(),
        'pre-registered children' => ExpectedChild::query()->count(),
        'school consents' => ConsentGrant::query()->count(),
        'kiosks' => Kiosk::query()->count(),
        'consent tokens' => ConsentToken::query()->count(),
        'outbound messages' => OutboundMessage::query()->count(),
    ];
    foreach ($counts as $what => $n) {
        $this->line(($this->option('dry-run') ? 'Would purge ' : 'Purging ')."$n $what");
    }
    if ($this->option('dry-run')) {
        return 0;
    }

    DB::transaction(function () {
        ConsentToken::query()->delete();
        OutboundMessage::query()->delete();
        Guardian::query()->delete();
        Household::query()->delete(); // the family forms: parent, emergency and companion details
        ExpectedChild::query()->delete(); // names from school lists
        ConsentGrant::query()->delete(); // school representatives' details (DECISIONS 109)
        // Team outputs (cards, ratings, votes) are kept for the hand-over, but no longer say which teen made them.
        TeamDevice::query()->delete();
        IdeaCard::query()->update(['registration_id' => null]);
        Rating::query()->update(['registration_id' => null]);
        DeckAnswer::query()->update(['registration_id' => null]);
        BonusEntry::query()->update(['registration_id' => null]);
        Remix::query()->update(['registration_id' => null]);
        DeclarationVote::query()->where('voter', 'like', 'r:%')->each(fn ($v) => $v->update(['voter' => 'x:'.$v->id]));
        PeoplesChoiceVote::query()->where('voter', 'like', 'r:%')->each(fn ($v) => $v->update(['voter' => 'x:'.$v->id]));
        // Feedback stays for the report; the hash that stopped repeats goes.
        FeedbackResponse::query()->update(['voter_hash' => null]);
        CardVote::query()->where('voter', 'like', 'r:%')->each(fn ($v) => $v->update(['voter' => 'x:'.$v->id]));
        // Keep codes, ages, counties and team links for anonymous statistics; drop everything that identifies a person.
        Registration::query()->update([
            'first_name' => null, 'child_name' => null, 'access_needs' => null, 'full_name' => null, 'organisation' => null,
            'email' => null, 'phone' => null, 'qr_token' => null,
        ]);
        DB::table('sessions')->delete();
        // The audit log names staff and holds IP addresses; it goes too, leaving only how long it was.
        $n = AuditLog::query()->count();
        AuditLog::query()->delete();
        AuditLog::create(['action' => 'audit.purged', 'meta' => ['entries' => $n]]);
        DB::table('notifications')->delete();
        Audit::record('data.purge');
    });
    // Backups hold the data just purged.
    $removed = app(BackupService::class)->deleteAll();
    $this->line("Deleted {$removed} backups.");
    $this->info('Personal data purged.');

    return 0;
})->purpose('Delete personal data after the data-deletion date');

/*
| Before real registrations open: removes every registration, guardian, consent link, team,
| rating, line, score and SMS log (the demo sample data and any test sign-ups). Keeps the
| staff logins unless --remove-demo-users. Set SEED_DEMO_DATA=false first, or the next
| deploy puts the sample data back.
*/
Artisan::command('genalpha:reset-registrations {--force : Skip the confirmation question} {--remove-demo-users : Also delete the four demo logins}', function () {
    if (config('genalpha.seed_demo_data')) {
        $this->error('SEED_DEMO_DATA is still on, so the next deploy would add the sample data again.');
        $this->line('Set SEED_DEMO_DATA=false in the server .env, run: php artisan config:cache, then run this again.');

        return 1;
    }

    $counts = [
        'registrations' => Registration::query()->count(),
        'guardians' => Guardian::query()->count(),
        'family forms' => Household::query()->count(),
        'pre-registered children' => ExpectedChild::query()->count(),
        'school consents' => ConsentGrant::query()->count(),
        'teams' => Team::query()->count(),
        'ratings' => Rating::query()->count(),
        'declaration lines' => DeclarationLine::query()->count(),
        'scores' => Score::query()->count(),
        'SMS log entries' => OutboundMessage::query()->count(),
    ];
    // One event: the install's own. Other events' records are untouched (DECISIONS 119).
    $this->line('Event: '.Event::current()->name);
    foreach ($counts as $what => $n) {
        $this->line("  {$n} {$what}");
    }
    if (! $this->option('force') && $this->ask('This deletes all of the above for good. Type RESET to go ahead') !== 'RESET') {
        $this->warn('Nothing changed.');

        return 1;
    }

    DB::transaction(function () {
        Score::query()->delete();
        Rating::query()->delete();
        DeclarationLine::query()->delete();
        OutboundMessage::query()->delete();
        ConsentToken::query()->delete();
        Guardian::query()->delete();
        Registration::query()->delete();
        Household::query()->delete();
        ExpectedChild::query()->delete();
        ConsentGrant::query()->delete();
        Kiosk::query()->delete(); // a rehearsal's tablets stop working, and their counts start again
        User::query()->whereIn('team_id', Team::query()->select('id'))->update(['team_id' => null]);
        Team::query()->delete(); // also removes idea cards, votes, nudges and joined screens
        DB::table('live_states')->where('event_id', Event::current()->id)->delete();
        DB::table('phase_logs')->where('event_id', Event::current()->id)->delete();
        DB::table('lightning_rounds')->where('event_id', Event::current()->id)->delete(); // bonus answers went with their teams
        DB::table('calibration_scores')->where('event_id', Event::current()->id)->delete();
        DB::table('peoples_choice_votes')->where('event_id', Event::current()->id)->delete(); // declaration votes and remixes went with their lines and teams
        DB::table('feedback_responses')->where('event_id', Event::current()->id)->delete();
        User::query()->where('email', 'like', 'sample.judge%@example.org')->delete();
        if ($this->option('remove-demo-users')) {
            User::query()->where('email', 'like', '%@genalpha.okjtech.co.ke')->delete();
        }
        Audit::record('data.reset');
    });
    $this->info('Done. Codes start again at T-0001, M-0001, C-0001 and J-0001.');

    return 0;
})->purpose('Clear sample and test registrations before real sign-ups open');

/*
| Creates or updates a staff login (organiser, safeguarding_lead, judge, mentor) and prints a
| fresh random password once. Use this for real staff instead of sharing the demo logins.
*/
Artisan::command('genalpha:staff {email} {role} {name?}', function (string $email, string $role) {
    if (! array_key_exists($role, User::ROLES)) {
        $this->error('Role must be one of: '.implode(', ', array_keys(User::ROLES)));

        return 1;
    }
    $password = Str::password(20, symbols: false);
    $user = User::query()->updateOrCreate(['email' => strtolower($email)], [
        'name' => $this->argument('name') ?: Str::headline(strtok($email, '@')),
        'role' => $role,
        'password' => Hash::make($password),
    ]);
    Audit::record('staff.manage', null, ['role' => $role]);
    $this->info("{$user->email} ({$role})");
    $this->line("Password, shown once: {$password}");

    return 0;
})->purpose('Create or update a staff login with a fresh password');

/*
| Backups (roadmap v3, J7): nightly encrypted zip of the database in storage/app/private/backups,
| the latest 14 kept. Each one is opened and checked right after it is written.
*/
/*
| A staff member lost their phone and their recovery codes: turn two-step sign-in off for them,
| so they set it up again at their next sign-in (roadmap v3, J3).
*/
Artisan::command('genalpha:reset-two-factor {email}', function (TwoFactor $twoFactor) {
    $user = User::query()->where('email', strtolower($this->argument('email')))->first();
    if (! $user) {
        $this->error('No staff login with that email.');

        return 1;
    }
    $twoFactor->disable($user);
    $user->flushCredentials();
    DB::table('sessions')->where('user_id', $user->id)->delete();
    Audit::record('staff.two_factor_reset', null, ['role' => $user->role]);
    $this->info('Two-step sign-in and passkeys reset. They sign in with their password and set it up again.');

    return 0;
})->purpose('Turn off two-step sign-in and passkeys for a staff member who lost their phone');

/*
| The email check for a staff member whose mail never arrives (roadmap v3, J3): marks their
| address as confirmed. Check with them in person first.
*/
Artisan::command('genalpha:verify-staff {email}', function () {
    $user = User::query()->where('email', strtolower($this->argument('email')))->first();
    if (! $user) {
        $this->error('No staff login with that email.');

        return 1;
    }
    $user->markEmailAsVerified();
    Audit::record('staff.email_verified_by_hand', null, ['role' => $user->role]);
    $this->info('Email marked as confirmed. They set up two-step sign-in at their next sign-in.');

    return 0;
})->purpose('Mark a staff email as confirmed when the email link cannot reach them');

/* Sends one plain test email, to check the server's mail set-up (scripts/server-mail-setup.sh). */
Artisan::command('genalpha:mail-test {to}', function () {
    $to = (string) $this->argument('to');
    if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $this->error('That is not an email address.');

        return 1;
    }
    if (in_array(config('mail.default'), ['log', 'array'], true)) {
        $this->warn('MAIL_MAILER is '.config('mail.default').': the email is written to the log, not sent.');
    }
    \Illuminate\Support\Facades\Mail::raw('This is a test from the Toto Tech Fest staff toolkit. If you can read it, staff email checks will arrive.', function ($m) use ($to) {
        $m->to($to)->subject('Toto Tech Fest toolkit: test email');
    });
    $this->info('Sent. Check the inbox (and spam) in a minute. Gmail: open it, then "Show original" to see SPF, DKIM and DMARC pass.');

    return 0;
})->purpose('Send a test email to check the mail set-up');

Artisan::command('backups:run', function (BackupService $backups) {
    $path = $backups->run();
    $this->info('Backup written and checked: '.basename($path).' ('.round(filesize($path) / 1024).' KB)');
})->purpose('Write an encrypted backup of the database now');

Artisan::command('backups:verify {file? : A backup file name or path; the newest if left out}', function (BackupService $backups) {
    $file = $this->argument('file');
    $path = $file ? ($backups->path(basename($file)) ?? (is_file($file) ? $file : null)) : ($backups->list() ? $backups->path($backups->list()[0]['name']) : null);
    if (! $path) {
        $this->error('No backup found.');

        return 1;
    }
    $manifest = $backups->verify($path);
    $this->info(basename($path).' opens with the backup password and matches its manifest ('.array_sum($manifest['tables']).' rows in '.count($manifest['tables']).' tables, made '.$manifest['created_at'].').');

    return 0;
})->purpose('Check that a backup opens and is complete');

Artisan::command('backups:restore {file : A backup file name or path} {--force : Skip the confirmation question}', function (BackupService $backups) {
    $file = $this->argument('file');
    $path = $backups->path(basename($file)) ?? (is_file($file) ? $file : null);
    if (! $path) {
        $this->error('No such backup.');

        return 1;
    }
    $manifest = $backups->verify($path);
    $this->line('Backup from '.$manifest['created_at'].': '.array_sum($manifest['tables']).' rows.');
    if (! $this->option('force') && $this->ask('This replaces the current data with the backup. Type RESTORE to go ahead') !== 'RESTORE') {
        $this->warn('Nothing changed.');

        return 1;
    }
    $backups->restore($path);
    Audit::record('backup.restore', basename($path));
    $this->info('Restored. Run php artisan genalpha:sync-content if the settings look out of date.');

    return 0;
})->purpose('Replace the database contents with a backup');

Artisan::command('backups:password', function () {
    $this->line(config('genalpha.backup_password') ? 'The backup password is BACKUP_PASSWORD in .env.' : 'Backup password (derived from APP_KEY): '.BackupService::password());
    $this->warn('Keep it in a password manager, not with the backup files.');
})->purpose('Show the password that opens the backup zips');

/*
| Alerts that come from time passing rather than from an action (roadmap v3, K1). Hourly.
*/
Artisan::command('genalpha:alerts', function () {
    $waiting = Registration::query()->where('role', 'teen')->where('status', '!=', 'withdrawn')
        ->where('created_at', '<', now()->subHours(48))
        ->whereHas('guardian', fn ($q) => $q->where('consent_status', 'pending'))
        ->count();
    if ($waiting > 0) {
        Alerts::raise('consent', 'consent:'.now()->format('Ymd'),
            $waiting === 1 ? '1 teen waiting over 48 hours for consent' : "{$waiting} teens waiting over 48 hours for consent",
            'Their parents have not answered yet. Resend the consent SMS from Overview.', '/admin');
    }
    $this->info("Consent waiting over 48 hours: {$waiting}");
})->purpose('Raise staff alerts for things that are overdue');

// The System health page's "Scheduled tasks" check reads this: it shows whether cron runs schedule:run.
Schedule::call(fn () => \App\Health\Health::heartbeat())->everyMinute()->name('health-heartbeat');
Schedule::command('genalpha:alerts')->hourly()->withoutOverlapping();
Schedule::command('backups:run')->dailyAt('01:30')->withoutOverlapping();
Schedule::command('hatua:plan-reminders')->dailyAt('08:10')->withoutOverlapping();
Schedule::command('genalpha:purge-personal-data --if-due')->dailyAt('02:30')->withoutOverlapping();
