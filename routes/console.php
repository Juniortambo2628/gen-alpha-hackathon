<?php

use App\Models\ConsentGrant;
use App\Models\ConsentToken;
use App\Models\DeclarationLine;
use App\Models\Event;
use App\Models\ExpectedChild;
use App\Models\Guardian;
use App\Models\Household;
use App\Models\Kiosk;
use App\Models\OutboundMessage;
use App\Models\Rating;
use App\Models\Registration;
use App\Models\Score;
use App\Models\StaffInvitation;
use App\Models\Team;
use App\Models\User;
use App\Services\BackupService;
use App\Services\PersonalDataPurge;
use App\Services\PersonErasure;
use App\Services\TwoFactor;
use App\Support\Alerts;
use App\Support\Audit;
use App\Support\ContentSync;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

Artisan::command('genalpha:sync-content', function () {
    ContentSync::run();
    $this->info('Event settings and public copy synced.');
})->purpose('Copy config/event.php and database/content/site.php into the database');

/*
| Deletes each event's personal data on or after that event's own data-deletion date (GenAlpha's: 9 February 2027,
| the date the public pages promise; DECISIONS 133). Scheduled daily with --if-due, which purges every event that is
| due and does nothing for the rest. By hand, for one event: --dry-run shows the counts; --force runs it early.
*/
Artisan::command('genalpha:purge-personal-data {--event= : The event\'s link name; the site\'s own event if left out} {--force : Run even before the deletion date} {--if-due : Every event that is due, quietly nothing otherwise} {--dry-run}', function (PersonalDataPurge $purge) {
    if ($this->option('if-due')) {
        $events = $purge->due();
    } else {
        $event = $this->option('event') ? Event::query()->where('slug', $this->option('event'))->first() : Event::current();
        if (! $event) {
            $this->error('No event with that link name.');

            return 1;
        }
        $on = PersonalDataPurge::dueOn($event);
        if (! $this->option('force') && ! $this->option('dry-run') && (! $on || now()->lt($on))) {
            $this->error($on ? "Not yet: personal data is kept until {$on->toDateString()}. Use --force to override." : 'This event has no deletion date. Use --force to purge it now.');

            return 1;
        }
        $events = collect([$event]);
    }

    $failed = 0;
    foreach ($events as $event) {
        $this->line("Event: {$event->name}");
        foreach ($purge->counts($event) as $what => $n) {
            $this->line(($this->option('dry-run') ? 'Would purge ' : 'Purging ')."$n $what");
        }
        if ($this->option('dry-run')) {
            continue;
        }
        try {
            $replaced = $purge->run($event);
            $this->info('Personal data purged.'.($replaced ? " A new backup replaced {$replaced} older ones." : ''));
        } catch (Throwable $e) {
            report($e); // the next event still has its turn; this one is tried again tomorrow
            $this->error("Could not finish {$event->name}: ".$e->getMessage());
            $failed++;
        }
    }

    return $failed ? 1 : 0;
})->purpose('Delete personal data after the data-deletion date');

/*
| Withdrawn and declined registrations lose their details after 14 days, as the public pages say (DECISIONS 137).
| Every event, each on its own; one that fails stops no other.
*/
Artisan::command('genalpha:erase-withdrawn {--dry-run : Only say how many}', function (PersonErasure $erasure) {
    $failed = 0;
    $before = Event::current();
    foreach (Event::query()->orderBy('id')->get() as $event) {
        Event::use($event);
        try {
            $n = $this->option('dry-run') ? PersonErasure::overdue()->count() : $erasure->eraseOverdue();
            $this->line("{$event->name}: ".($this->option('dry-run') ? 'would delete' : 'deleted')." the details of {$n} withdrawn registrations");
        } catch (Throwable $e) {
            report($e);
            $this->error("Could not finish {$event->name}.");
            $failed++;
        }
    }
    Event::use($before);

    return $failed ? 1 : 0;
})->purpose('Delete the details of people who withdrew over 14 days ago');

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
    $user->passkeys()->delete();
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
    $this->warn('Its password still works as it was set. If they did not make this login themselves, send them a set-password link from Staff.');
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
    Mail::raw('This is a test from the Toto Tech Fest staff toolkit. If you can read it, staff email checks will arrive.', function ($m) use ($to) {
        $m->to($to)->subject('Toto Tech Fest toolkit: test email');
    });
    $this->info('Sent. Check the inbox (and spam) in a minute. Gmail: open it, then "Show original" to see SPF, DKIM and DMARC pass.');

    return 0;
})->purpose('Send a test email to check the mail set-up');

Artisan::command('backups:run', function (BackupService $backups) {
    $path = $backups->run();
    $this->info('Backup written and checked: '.basename($path).' ('.round(filesize($path) / 1024).' KB)');
})->purpose('Write an encrypted backup of the database now');

// The kit's own backups:create writes an unencrypted zip, so here the name does what backups:run does (DECISIONS 136).
Artisan::command('backups:create', fn () => $this->call('backups:run'))->purpose('The same as backups:run');

Artisan::command('backups:verify {file? : A backup file name or path; the newest if left out} {--restore : Also try it out: restore it into an empty database in memory}', function (BackupService $backups) {
    $file = $this->argument('file');
    $path = $file ? ($backups->path(basename($file)) ?? (is_file($file) ? $file : null)) : ($backups->list() ? $backups->path($backups->list()[0]['name']) : null);
    if (! $path) {
        $this->error('No backup found.');

        return 1;
    }
    $manifest = $backups->verify($path);
    $this->info(basename($path).' opens with the backup password and matches its manifest ('.array_sum($manifest['tables']).' rows in '.count($manifest['tables']).' tables, made '.$manifest['created_at'].').');
    if ($this->option('restore')) {
        if (! extension_loaded('pdo_sqlite')) {
            $this->warn('Not tried out: this server has no SQLite for PHP (php8.3-sqlite3).');

            return 0;
        }
        try {
            $backups->rehearse($path);
        } catch (Throwable $e) {
            report($e);
            Alerts::raise('backup', 'backup-restore:'.now()->format('Ymd'), 'A backup would not restore',
                'The weekly trial of the newest backup failed. Tell the server owner.', '/admin/health', 'site');
            $this->error('It does not restore: '.$e->getMessage());

            return 1;
        }
        $this->info('It restores: every row came back in an empty database.');
    }

    return 0;
})->purpose('Check that a backup opens and is complete');

Artisan::command('backups:restore {file : A backup file name or path} {--force : Skip the confirmation question} {--no-safety-copy : Do not back up the current data first, for a database too damaged to back up}', function (BackupService $backups) {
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
    if (! $this->option('no-safety-copy')) {
        $this->info('The current data is saved first, as '.basename($backups->run(keep: basename($path))).'. Restore that to undo this.');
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
    // Every organisation's events that are still to come or on today (DECISIONS 134); one that fails stops no other.
    $total = 0;
    $before = Event::current();
    foreach (Event::query()->where('status', Event::PUBLISHED)->orderBy('id')->get()->reject->isOver() as $event) {
        try {
            Event::use($event);
            $waiting = Registration::query()->where('role', 'teen')->where('status', '!=', 'withdrawn')
                ->where('created_at', '<', now()->subHours(48))
                ->whereHas('guardian', fn ($q) => $q->where('consent_status', 'pending'))
                ->count();
            if ($waiting > 0) {
                Alerts::raise('consent', 'consent:'.now()->format('Ymd'),
                    $waiting === 1 ? '1 teen waiting over 48 hours for consent' : "{$waiting} teens waiting over 48 hours for consent",
                    "{$event->name}: their parents have not answered yet. Resend the consent message from Overview.", '/admin');
            }
            $total += $waiting;
        } catch (Throwable $e) {
            report($e);
        }
    }
    Event::use($before);
    $this->info("Consent waiting over 48 hours: {$total}");
})->purpose('Raise staff alerts for things that are overdue');

// The kit schedules System health's heartbeat itself (okjt.health.scheduler).
// Emails wait in the queue (DECISIONS 142). Each server also has a worker of its own in cron; this one means a site
// where that line was forgotten still sends them. Two workers never take the same job.
Schedule::command('queue:work --stop-when-empty --max-time=50')->everyMinute()->withoutOverlapping(5)->runInBackground();
Schedule::command('queue:prune-failed --hours=168')->dailyAt('03:20');
Schedule::command('genalpha:alerts')->hourly()->withoutOverlapping();
Schedule::command('backups:run')->dailyAt('01:30')->withoutOverlapping();
Schedule::command('backups:verify --restore')->weeklyOn(0, '03:40')->withoutOverlapping();
Schedule::command('hatua:plan-reminders')->dailyAt('08:10')->withoutOverlapping();
Schedule::command('genalpha:purge-personal-data --if-due')->dailyAt('02:30')->withoutOverlapping();
Schedule::command('genalpha:erase-withdrawn')->dailyAt('02:15')->withoutOverlapping();
Schedule::command('hatua:reconcile-payments')->dailyAt('06:20')->withoutOverlapping();
Schedule::command('model:prune', ['--model' => [StaffInvitation::class]])->dailyAt('03:10');
