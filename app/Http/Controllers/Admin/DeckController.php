<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Team;
use App\Services\Deck;
use App\Support\DeckPdf;
use Inertia\Inertia;
use Inertia\Response;

/** Present mode on the hall screen, and the deck PDFs (organisers only). */
class DeckController extends Controller
{
    private function check(Team $team): void
    {
        abort_unless($team->event_id === Event::current()->id, 404);
    }

    public function present(Team $team): Response
    {
        $this->check($team);
        $event = Event::current();
        $teams = $event->teams()->orderBy('number')->get(['id', 'number']);
        $at = $teams->search(fn ($t) => $t->id === $team->id);

        return Inertia::render('Present/Show', [
            'deck' => Deck::full($team),
            'pitchMinutes' => (int) $event->setting('pitch_minutes', 3),
            'prev' => $at > 0 ? $teams[$at - 1]->id : null,
            'next' => $teams[$at + 1]->id ?? null,
        ]);
    }

    public function pdf(Team $team): \Illuminate\Http\Response
    {
        $this->check($team);

        return DeckPdf::make(collect([$team]))->stream("deck-team-{$team->number}.pdf")->header('Cache-Control', 'private, no-store');
    }

    public function all(): \Illuminate\Http\Response
    {
        $teams = Event::current()->teams()->orderBy('number')->get();

        return DeckPdf::make($teams)->stream(Event::current()->fileName('all-decks.pdf'))->header('Cache-Control', 'private, no-store');
    }
}
