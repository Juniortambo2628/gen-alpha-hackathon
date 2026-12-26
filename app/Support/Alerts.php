<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Organisation;
use App\Models\Team;
use App\Models\User;
use App\Notifications\StaffAlert;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Raises staff alerts (roadmap v3, K1). Each alert has a key; the same key is not raised again for
 * the same person within a day, so a busy hour does not flood the bell.
 */
class Alerts
{
    public const KINDS = ['flag', 'consent', 'spread', 'feedback', 'sms', 'backup', 'notice', 'urgent', 'billing'];

    /** Whose bell an alert goes to. 'staff' and the roles are for organisers' notices (My day). */
    public const AUDIENCES = [
        'organisers' => ['organiser', 'safeguarding_lead'],
        'safeguarding' => ['safeguarding_lead'],
        'staff' => ['organiser', 'safeguarding_lead', 'judge', 'mentor'],
        'judges' => ['judge'],
        'mentors' => ['mentor'],
        'site' => ['organiser', 'safeguarding_lead'], // of the organisation that runs this site (DECISIONS 134)
    ];

    /** @param  'organisers'|'safeguarding'|'staff'|'judges'|'mentors'|'site'  $to */
    public static function raise(string $kind, string $key, string $title, string $message, ?string $link = null, string $to = 'organisers'): void
    {
        try {
            // What concerns the whole site (its backups, plan payments) goes to those who run it, whichever event is open.
            $event = $to === 'site' ? (Organisation::default()->homeEvent() ?? Event::current()) : Event::current();
            $users = User::query()->whereNull('disabled_at')->withRole(self::AUDIENCES[$to] ?? self::AUDIENCES['organisers'], $event)->get();
            foreach ($users as $user) {
                $seen = DatabaseNotification::query()
                    ->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->id)
                    ->where('created_at', '>=', now()->subDay())
                    ->where('data->key', $key)->where('data->event_id', $event->id)
                    ->exists();
                if (! $seen) {
                    $user->notify(new StaffAlert($kind, $key, $title, $message, $link, $event->id));
                }
            }
        } catch (\Throwable $e) {
            report($e); // an alert must never break the action that raised it
        }
    }

    /** Word-filter flags on something a team wrote: who should look, never what it said. */
    public static function flagged(Model $model, string $what, ?string $link = null): void
    {
        $flags = (array) ($model->flags ?? []);
        if (! $flags) {
            return;
        }
        $labels = collect($flags)->map(fn ($f) => WordFilter::LABELS[$f] ?? $f)->unique()->implode(', ');
        $team = $model->team_id ? Team::find($model->team_id)?->number : null;
        self::raise(
            'flag',
            'flag:'.class_basename($model).':'.$model->getKey(),
            $team ? "Team {$team}: {$what} to check" : ucfirst($what).' to check',
            "The word filter noticed: {$labels}. Nothing was blocked; please take a look.",
            $link,
        );
    }
}
