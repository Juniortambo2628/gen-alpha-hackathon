<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Score;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class JudgeController extends Controller
{
    public function index(Request $request): Response
    {
        $event = Event::current();
        $teams = $event->teams()->with('ratings')->orderBy('number')->get();
        $mine = Score::query()->where('user_id', $request->user()->id)->get()->keyBy('team_id');
        $clauses = $event->setting('clauses');

        return Inertia::render('Judge/Score', [
            'teams' => $teams->map(function (Team $t) use ($mine, $clauses) {
                $reddest = $t->ratings->where('colour', 'red')->first() ?? $t->ratings->where('colour', 'amber')->first();

                return [
                    'id' => $t->id,
                    'number' => $t->number,
                    'label' => $t->label(),
                    'stream' => $t->stream,
                    'reddest' => $reddest ? ($clauses[$reddest->clause] ?? $reddest->clause) : null,
                    'score' => isset($mine[$t->id]) ? ['criteria' => $mine[$t->id]->criteria, 'comment' => $mine[$t->id]->comment, 'total' => $mine[$t->id]->total] : null,
                ];
            }),
            'criteria' => collect($event->setting('criteria'))->map(fn ($c, $k) => ['key' => $k, 'label' => $c['label'], 'weight' => $c['weight']])->values(),
            'pitchMinutes' => $event->setting('pitch_minutes', 3),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $event = Event::current();
        $criteria = $event->setting('criteria');
        $rules = [
            'team_id' => ['required', Rule::exists('teams', 'id')->where('event_id', $event->id)],
            'comment' => ['nullable', 'string', 'max:280'],
        ];
        foreach (array_keys($criteria) as $k) {
            $rules["criteria.$k"] = ['required', 'integer', 'between:1,5'];
        }
        $data = $request->validate($rules, ['criteria.*.required' => 'Score every criterion.']);

        $scores = array_map('intval', array_intersect_key($data['criteria'], $criteria));
        $score = Score::updateOrCreate(
            ['team_id' => $data['team_id'], 'user_id' => $request->user()->id],
            ['criteria' => $scores, 'total' => Score::weightedTotal($scores, $criteria), 'comment' => $data['comment'] ?? null],
        );

        return back()->with('success', 'Score saved: '.rtrim(rtrim(number_format($score->total, 1), '0'), '.').' / 100.');
    }
}
