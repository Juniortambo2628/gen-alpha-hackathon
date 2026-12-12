<?php

namespace App\Services;

use App\Models\BonusEntry;
use App\Models\CalibrationScore;
use App\Models\DeclarationLine;
use App\Models\Event;
use App\Models\Rating;
use App\Models\Score;
use App\Models\User;

/**
 * "My day" (roadmap v4): the page staff land on. What is on now, what this person has to do
 * (each task one link and at most three steps, as @okjt/companion's MAX_STEPS), notices, and
 * the information they would otherwise ask for. Codes and counts only: no teen names.
 */
class MyDay
{
    public const MAX_STEPS = 3;

    public static function tasks(User $user, Event $event): array
    {
        if ($user->isOrganiser()) {
            return self::organiser($event);
        }

        return match ($user->role) {
            'judge' => self::judge($user, $event),
            'mentor' => self::mentor($user),
            default => [],
        };
    }

    private static function task(string $id, string $label, int $count, string $href, int $steps, string $doneLabel, ?string $description = null): array
    {
        return array_filter([
            'id' => $id,
            'label' => $count > 0 ? $label : $doneLabel,
            'description' => $count > 0 ? $description : null,
            'count' => $count > 0 ? $count : null,
            'href' => $href,
            'steps' => $steps,
            'done' => $count === 0,
        ], fn ($v) => $v !== null);
    }

    private static function organiser(Event $event): array
    {
        $regs = $event->registrations()->where('status', '!=', 'withdrawn')->get(['id', 'role', 'status', 'cleared']);
        $teens = $regs->where('role', 'teen');
        $waiting = $teens->where('status', 'pending_consent')->count();
        $toClear = $regs->where('role', '!=', 'teen')->where('cleared', false)->count();
        $consented = $teens->whereIn('status', ['confirmed', 'checked_in'])->count();
        $drawn = $event->teams()->exists();
        $teamIds = $event->teams()->pluck('id');
        $lines = DeclarationLine::query()->whereIn('team_id', $teamIds)->where('approved', false)->count();

        return [
            self::task('consent', 'Chase consent links', $waiting, '/admin/registrations?status=pending_consent', 2,
                'Every consent link is answered', 'Resend the link to each waiting parent'),
            self::task('clear', 'Clear adults', $toClear, '/admin/registrations?role=adults', 2,
                'Every adult is cleared', 'Check their safeguarding and mark them cleared'),
            self::task('draw', 'Run the team draw', ! $drawn && $consented > 0 ? 1 : 0, '/admin/teams', 2,
                $drawn ? 'Teams are drawn' : 'Team draw: waiting for consented teens', 'Draw teams from the consented teens'),
            self::task('lines', 'Approve declaration lines', $lines, '/admin/wall', 2,
                'No lines waiting for the wall', 'Approve or remove each line before it shows'),
        ];
    }

    private static function judge(User $user, Event $event): array
    {
        $teams = $event->teams()->count();
        $scored = Score::query()->where('user_id', $user->id)->where('round', 'deck')->whereIn('team_id', $event->teams()->pluck('id'))->count();
        $calibrated = CalibrationScore::query()->where('event_id', $event->id)->where('user_id', $user->id)->exists();

        $finalists = $event->teams()->whereNotNull('shortlisted_at')->pluck('id');
        $pitched = $finalists->isEmpty() ? 0 : Score::query()->where('user_id', $user->id)->where('round', 'pitch')->whereIn('team_id', $finalists)->count();

        return [
            self::task('calibrate', 'Score the practice deck', $calibrated ? 0 : 1, '/judge', 3,
                'Practice deck scored', 'So the panel scores the same way'),
            self::task('score', 'Score every deck', max(0, $teams - $scored), '/judge', 3,
                $teams ? 'Every deck scored' : 'No teams to score yet', 'Decks: pick a team, score, save'),
            ...($finalists->isNotEmpty() ? [self::task('pitch', 'Score the pitches', max(0, $finalists->count() - $pitched), '/judge', 3,
                'Every pitch scored', 'Pitches: the shortlisted teams')] : []),
        ];
    }

    private static function mentor(User $user): array
    {
        if (! $user->team_id) {
            return [['id' => 'team', 'label' => 'Open your team session', 'description' => 'Pick your team at the top', 'href' => '/mentor', 'steps' => 2]];
        }
        $ratings = Rating::query()->where('team_id', $user->team_id)->whereNull('confirmed_at')->count();
        $bonus = BonusEntry::query()->where('team_id', $user->team_id)->whereNull('ticked_at')->count();
        $lines = DeclarationLine::query()->where('team_id', $user->team_id)->where('approved', false)->count();

        return [
            self::task('ratings', 'Confirm ratings', $ratings, '/mentor?section=ratings', 2,
                'Ratings confirmed', 'Ratings your team saved, waiting for you'),
            self::task('bonus', 'Tick bonus answers', $bonus, '/mentor?section=bonus', 2,
                'No bonus answers waiting'),
            self::task('lines', 'Check declaration lines', $lines, '/mentor?section=lines', 2,
                'No lines waiting'),
        ];
    }

    /** One-way notices: the newest staff-bell notifications for this person. */
    public static function notices(User $user): array
    {
        return $user->notifications()->latest()->limit(6)->get()->map(fn ($n) => [
            'id' => $n->id,
            'title' => $n->data['title'] ?? 'Notice',
            'body' => $n->data['message'] ?? null,
            'at' => $n->created_at?->format('D j M, H:i'),
            'urgent' => in_array($n->data['kind'] ?? null, ['flag', 'urgent'], true),
        ])->values()->all();
    }

    /** The information centre: facts from the event settings, and the rules every adult works to. */
    public static function info(Event $event, User $user): array
    {
        $s = fn ($k, $d = '') => (string) $event->setting($k, $d);
        $programme = collect($event->phases())->map(fn ($p) => $p['title'].' ('.$p['minutes'].' min)')->implode('; ');

        $sections = [
            ['id' => 'venue', 'title' => 'Venue and times', 'body' => trim(
                $s('date_label').'. '.$s('venue').'. Doors '.$s('doors_open_time').', check-in '.$s('check_in_time')
                .', hackathon '.$s('start_time').' to '.$s('end_time').', Toto Tank pitches '.$s('toto_tank_time').'.')],
            ['id' => 'programme', 'title' => 'Programme', 'body' => $programme ?: 'The run of show is not set yet.'],
            ['id' => 'rules', 'title' => 'The rules', 'body' => 'Teens are codes, never names, on any shared screen. No photos of teens. '
                .'Adults never message teens: there is no chat, only the fixed nudges. Stay where other adults can see you.'],
            ['id' => 'safeguarding', 'title' => 'Safeguarding', 'body' => 'Any worry about a child goes to the Safeguarding Lead straight away, '
                .'in person at the help desk. Do not investigate or write it in the app.'],
            ['id' => 'contact', 'title' => 'Organisers', 'body' => 'Lawyers Hub: '.$s('contact_phone').', '.$s('contact_email').'.'],
        ];
        $faqs = [
            ['q' => 'A teen tells me their name or shows their face on screen. What do I do?', 'a' => 'Nothing goes on a shared screen with a name. Ask them to use their code, and tell an organiser if it was shown.'],
            ['q' => 'A screen will not load.', 'a' => 'Refresh it. Team screens sign in again with the team code; an organiser can sign out all screens from the team workspace.'],
            ['q' => 'Who can see teen names?', 'a' => 'Only the Safeguarding Lead.'],
        ];
        if ($user->role === 'judge') {
            $faqs[] = ['q' => 'Can I change a score?', 'a' => 'Yes, until results are published: pick the team again and save.'];
        }
        if ($user->role === 'mentor') {
            $faqs[] = ['q' => 'How do I tell my team something?', 'a' => 'Send a nudge from the team session. Talk to them in person for anything else.'];
        }

        return ['sections' => $sections, 'faqs' => $faqs];
    }
}
