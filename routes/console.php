<?php

use App\Models\ConsentToken;
use App\Models\Event;
use App\Models\Guardian;
use App\Models\OutboundMessage;
use App\Models\Registration;
use App\Support\ContentSync;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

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
        // Keep codes, ages, counties and team links for anonymous statistics; drop everything that identifies a person.
        Registration::query()->update([
            'first_name' => null, 'access_needs' => null, 'full_name' => null, 'organisation' => null,
            'email' => null, 'phone' => null, 'qr_token' => null,
        ]);
        DB::table('sessions')->delete();
    });
    $this->info('Personal data purged.');

    return 0;
})->purpose('Delete personal data after the data-deletion date');

Schedule::command('genalpha:purge-personal-data --if-due')->dailyAt('02:30')->withoutOverlapping();
