<?php

namespace App\Services;

use App\Models\Event;
use App\Models\User;

/**
 * What to check before an event is published (ROADMAP-V5 B3 stage 5, DECISIONS 130), shown on Event basics next to
 * Publish. An item that is `needed` stops publishing until it is done; a `check` is worth a look but does not.
 */
final class EventChecklist
{
    /** @return list<array{key: string, level: 'needed'|'check', ok: bool, text: string, href: string}> */
    public static function for(Event $event): array
    {
        $items = [];
        $add = function (string $key, string $level, bool $ok, string $text, string $href) use (&$items) {
            $items[] = compact('key', 'level', 'ok', 'text', 'href');
        };

        $add('contact', 'needed', filled($event->setting('contact_email')),
            'A contact email, for the public pages and the emails to families.', '/admin/event/basics');

        $adultsOnly = $event->setting('audience', 'school') !== 'school';
        $add('consent', 'needed', ! $adultsOnly || ConsentPaths::selfOn($event),
            $adultsOnly ? 'Adults can consent for themselves: this event is for adults.' : 'A way to consent: the parent’s link is always on.', '/admin/event/consent');

        // The organisation's plan (DECISIONS 131): live events at a time, events a year, participants an event.
        $block = Plans::publishBlock($event);
        $add('plan', 'needed', $block === null, $block ?? 'Within your plan ('.Plans::of($event->organisation)['name'].').', '/admin/billing');

        $phases = $event->phases();
        $add('phases', 'needed', $phases !== [], 'A run of show with at least one phase.', '/admin/settings');

        $opened = array_merge(...array_column($phases, 'unlocks') ?: [[]]);
        $closed = array_values(array_filter($event->unlockables(), fn ($u) => ! in_array($u['key'], $opened, true)));
        $add('unlocks', 'check', $closed === [], $closed === []
            ? 'Every deck step is opened by a phase.'
            : 'No phase opens '.self::list(array_map(fn ($u) => '“'.preg_replace('/^Step: /', '', $u['label']).'”', $closed)).': teams cannot start '.(count($closed) === 1 ? 'it' : 'them').'.',
            '/admin/settings');

        $noQuestion = array_values(array_filter($event->tracks(), fn ($t) => trim($t['question']) === ''));
        $add('questions', 'check', $noQuestion === [], $noQuestion === []
            ? 'Every track has its question.'
            : self::list(array_map(fn ($t) => $t['label'], $noQuestion)).(count($noQuestion) === 1 ? ' has' : ' have').' no question for teams to answer.',
            '/admin/event/challenge');

        foreach (['judge' => 'judges', 'mentor' => 'mentors'] as $role => $plural) {
            $n = User::query()->withRole($role, $event)->whereNull('disabled_at')->count();
            $add($plural, 'check', $n > 0, $n > 0 ? ucfirst($plural).': '.$n.' on staff.' : "No {$plural} on staff yet: invite them on Staff accounts.", '/admin/staff');
        }

        $teams = (int) $event->setting('capacity.teams', 0);
        $shortlist = (int) $event->setting('shortlist', 5);
        $add('shortlist', 'check', $shortlist <= $teams, $shortlist <= $teams
            ? "{$shortlist} of up to {$teams} teams pitch."
            : "{$shortlist} teams pitch, but there are at most {$teams} teams.", '/admin/event/judging');

        $people = (int) $event->setting('capacity.teens', 0);
        $max = (int) $event->setting('team_size.max', 8);
        $add('team_size', 'check', $people <= $teams * $max, $people <= $teams * $max
            ? "{$people} participants fit in {$teams} teams of up to {$max}."
            : "{$people} participants do not fit in {$teams} teams of up to {$max}: allow bigger teams, or more of them.", '/admin/event/judging');

        return $items;
    }

    /** The needed items still open: publishing waits for these. */
    public static function blocking(Event $event): array
    {
        return array_values(array_filter(self::for($event), fn ($i) => $i['level'] === 'needed' && ! $i['ok']));
    }

    private static function list(array $words): string
    {
        return count($words) < 2 ? implode('', $words) : implode(', ', array_slice($words, 0, -1)).' and '.end($words);
    }
}
