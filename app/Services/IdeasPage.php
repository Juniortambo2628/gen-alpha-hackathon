<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Team;

/**
 * "What happened to our ideas" (/ideas): each team's deck title, its declaration line and the State
 * Department's response. Public, by team number only, and shown only once an organiser publishes it.
 */
class IdeasPage
{
    public static function published(Event $event): bool
    {
        return (bool) $event->setting('ideas_published', false);
    }

    public static function teams(Event $event): array
    {
        return $event->teams()->with(['lines' => fn ($q) => $q->where('approved', true)->orderBy('id')])->orderBy('number')->get()
            ->map(fn (Team $t) => [
                'id' => $t->id,
                'label' => $t->label(),
                'title' => $t->deckAnswers()->where('step', 'team')->where('field', 'name')->value('value'),
                'rule' => $t->deckAnswers()->where('step', 'rewrite')->where('field', 'rule')->value('value'),
                'lines' => $t->lines->pluck('text')->values()->all(),
                'response' => $t->ideas_response,
                'respondedOn' => $t->ideas_response_at?->format('j F Y'),
            ])->all();
    }

    public static function setPublished(Event $event, bool $on): void
    {
        $overrides = $event->overrides ?? [];
        if ($on) {
            $overrides['ideas_published'] = true;
        } else {
            unset($overrides['ideas_published']);
        }
        $event->applyOverrides($overrides);
        Event::forgetCurrent();
    }
}
