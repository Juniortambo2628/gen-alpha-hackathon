<?php

namespace App\Support;

use App\Models\Event;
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
    public const KINDS = ['flag', 'consent', 'spread', 'feedback', 'sms', 'backup', 'notice', 'urgent'];

    /** Whose bell an alert goes to. 'staff' and the roles are for organisers' notices (My day). */
    public const AUDIENCES = [
        'organisers' => ['organiser', 'safeguarding_lead'],
        'safeguarding' => ['safeguarding_lead'],
        'staff' => ['organiser', 'safeguarding_lead', 'judge', 'mentor'],
        'judges' => ['judge'],
        'mentors' => ['mentor'],
    ];

    /** @param  'organisers'|'safeguarding'|'staff'|'judges'|'mentors'  $to */
    public static function raise(string $kind, string $key, string $title, string $message, ?string $link = null, string $to = 'organisers'): void
    {
        try {
            $users = User::query()->whereNull('disabled_at')->withRole(self::AUDIENCES[$to] ?? self::AUDIENCES['organisers'])->get();
            foreach ($users as $user) {
                $seen = DatabaseNotification::query()
                    ->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->id)
                    ->where('created_at', '>=', now()->subDay())
                    ->where('data->key', $key)
                    ->exists();
                if (! $seen) {
                    $user->notify(new StaffAlert($kind, $key, $title, $message, $link, Event::current()->id));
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
