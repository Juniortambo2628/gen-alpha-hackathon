<?php

namespace App\Services;

use App\Models\BonusEntry;
use App\Models\CalibrationScore;
use App\Models\DeclarationLine;
use App\Models\Event;
use App\Models\Rating;
use App\Models\Score;
use App\Models\User;
use App\Support\OrgProfile;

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
                .', hackathon '.$s('start_time').' to '.$s('end_time')
                .(OrgProfile::festival($event->organisation) ? ', Toto Tank pitches '.$s('toto_tank_time') : '').'.')],
            ['id' => 'programme', 'title' => 'Programme', 'body' => $programme ?: 'The run of show is not set yet.'],
            ['id' => 'rules', 'title' => 'The rules', 'body' => 'Teens are codes, never names, on any shared screen. No photos of teens. '
                .'Adults never message teens: there is no chat, only the fixed nudges. Stay where other adults can see you.'],
            ['id' => 'safeguarding', 'title' => 'Safeguarding', 'body' => 'Any worry about a child goes to the Safeguarding Lead straight away, '
                .'in person at the help desk. Do not investigate or write it in the app.'],
            ['id' => 'contact', 'title' => 'Organisers', 'body' => self::org().': '.implode(', ', array_filter([$s('contact_phone'), $s('contact_email')])).'.'],
        ];
        $faqs = [
            ['q' => 'A teen tells me their name or shows their face on screen. What do I do?', 'a' => 'Nothing goes on a shared screen with a name. Ask them to use their code, and tell an organiser if it was shown.'],
            ['q' => 'A screen will not load.', 'a' => 'Refresh it. Team screens sign in again with the team code; an organiser can sign out all screens from the team workspace.'],
            ['q' => 'Who can see teen names?', 'a' => 'Only the Safeguarding Lead.'],
        ];
        if ($user->role === 'judge') {
            $faqs[] = ['q' => 'Can I change a score?', 'a' => 'Yes, until results are published: pick the team again and press Update score.'];
            $faqs[] = ['q' => 'Do I score every team\'s pitch?', 'a' => 'Only the top 5 pitch. Every team\'s deck is scored first, and the decks choose the top 5.'];
        }
        if ($user->role === 'mentor') {
            $faqs[] = ['q' => 'How do I tell my team something?', 'a' => 'Talk to them in person. On screen there are only the fixed nudges on Team session: there is no chat with teens.'];
            $faqs[] = ['q' => 'A teen has no phone. Can they still vote?', 'a' => 'Yes. Pick their code under Answering for and hand them your screen: they tap their own dots and votes.'];
            $faqs[] = ['q' => 'My screen did not move to the new phase.', 'a' => 'Someone was typing. Tap Go There on the Now banner, or refresh the page.'];
        }

        return ['sections' => $sections, 'faqs' => $faqs];
    }

    /**
     * The person's day, step by step (owner's request, 12 Dec: "the guides to be very clear"). Each step names the
     * page and the button, in the order the day runs (DECISIONS 92, 95, 98, 99, 102). Codes, never names.
     */
    public static function guide(User $user): array
    {
        $s = fn (string $title, string $text, ?string $href = null) => array_filter(compact('title', 'text', 'href'));

        return match ($user->role) {
            'mentor' => [
                $s('Before 09:15: sign in', 'Sign in on your own phone or laptop at '.parse_url((string) config('app.url'), PHP_URL_HOST).' with the login from your welcome email. Keep it charged; it is your team\'s screen.'),
                $s('09:30: find your team', 'The organisers run the draw. Your team and its teen codes appear on Team session. Several mentors can share one team.', '/mentor'),
                $s('Open your team\'s screen', 'On Team session, press Open Team Workspace. It follows the phases by itself: when the organiser moves on, it jumps to the right place. If someone is typing, tap Go There instead.', '/mentor'),
                $s('Ask, then type the team\'s answers', 'Read each question out, let the teens decide, and type what they say. Pick a teen\'s code under Answering for to credit their idea to them.'),
                $s('Hand the screen over for their own choices', 'Dots, room votes and feedback are each teen\'s own tap, never yours. Pick their code and the screen says "Hand the screen to T-0007". Teens with a phone can use their pass card instead.'),
                $s('Confirm ratings and tick bonuses', 'Back on Team session: Ratings, to confirm colours typed on a teen\'s phone or the main screen (yours count as confirmed), Bonus ticks, and Declaration lines to send for approval. Nudges are fixed messages; talk to teens in person.', '/mentor'),
                $s('Pitch and close', 'If your team is in the top 5, help them practise. In the last phase, hand the screen round for the room vote and feedback. Press Back to Team Session when you are done.'),
            ],
            'judge' => [
                $s('Before 09:30: sign in and practise', 'Sign in and score the Practice deck (Save Practice Score). It shows how your scores compare with the other judges before anything counts.', '/judge'),
                $s('Know your panel', 'Law judges score the rule, tech judges the prototype and feasibility; everyone scores alignment, impact, innovation and child-centred design. Each criterion has a hint under it.'),
                $s('When "Judges pick the top 5" starts: score every deck', 'Under Decks, choose each team and tap through its deck and prototype, then Submit score. You can change a score until results are published.', '/judge'),
                $s('Top 5 pitch', 'Under Pitches, choose the team pitching and score clarity, answers and whether every voice was heard.', '/judge'),
                $s('If the organisers ask', 'When two judges are far apart on one criterion, an organiser may ask you to look again. Other judges do not see your scores; organisers do.'),
            ],
            'safeguarding_lead' => [
                $user->runsSite()
                    ? $s('Before doors open', 'Run System health and check Consent and safeguarding: only you see teen names. Keep your phone on you all day.', '/admin/health')
                    : $s('Before doors open', 'Check Consent and safeguarding: only you see teen names. Keep your phone on you all day.', '/admin/safeguarding'),
                $s('At check-in', 'Staff tick that '.self::org().' has each batch\'s parent consent before they add students. A teen with no consent does not take part.', '/admin/check-in'),
                $s('During the session', 'Watch the bell for flags (a phone number, a name or a word on a card); each opens the team\'s screen. Any worry about a child comes to you in person; nothing is written in the app.'),
                $s('Pick-up', 'Only the registered adult signs a teen out. '.(OrgProfile::festival(Event::current()->organisation) ? 'Hand any concern to Childline Kenya or the children officer on site.' : 'Pass on any concern as your organisation\'s safeguarding policy says.')),
            ],
            null => [], // nobody in this event (DECISIONS 120)
            default => [ // organisers
                $user->runsSite()
                    ? $s('Before doors open', 'Run System health: red means fix it. Check Run of show matches the programme, and that the live wall is open on the hall screen.', '/admin/health')
                    : $s('Before doors open', 'Check Run of show matches the programme, and that the live wall is open on the hall screen.', '/admin/live'),
                $s('From 09:15: check students in', 'On Check-in, Add students: tick that '.self::org().' has their consent, and each gets a code. Print Their Pass Cards and hand each teen theirs. Mentors and judges just sign in.', '/admin/check-in'),
                $s('09:30: run the draw', 'On Teams and draw, Run team draw. It puts the checked-in teens and every mentor into teams; to move a mentor, use the team picker beside their name. Print team list if you want it on paper.', '/admin/teams'),
                $s('Run the session', 'On Run of show, press Start, then Next phase as each one ends. Every team screen jumps to the right place and shows the countdown. Pause if the room needs it.', '/admin/live'),
                $s('Shortlist and pitches', 'When judges have scored the decks, open Judging results → Shortlist, press Pick the Top 5 (swap a team if needed), then Save Shortlist and move on to Top 5 pitch.', '/admin/results'),
                $s('Room vote and close', 'In the last phase, Open Vote on Run of show; teens vote on their pass card or on their mentor\'s screen. Close Vote, then announce the winners.', '/admin/live'),
                $s('After', 'Judging results → Hand-over and export has the hand-over report and the '.self::org().' export. The declaration PDF is on Run of show.', '/admin/results'),
            ],
        };
    }

    /** The organisation running the event, as staff know it (DECISIONS 122). */
    private static function org(): string
    {
        return (string) (rescue(fn () => Event::current()->organisation?->name, null, false) ?? config('hatua.organisation.name'));
    }
}
