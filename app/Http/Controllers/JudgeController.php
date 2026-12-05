<?php

namespace App\Http\Controllers;

use App\Models\CalibrationScore;
use App\Models\Event;
use App\Models\Score;
use App\Models\Team;
use App\Services\Deck;
use App\Services\Judging;
use App\Support\Alerts;
use App\Support\Audit;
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
        $criteria = $event->setting('criteria');
        $calibration = CalibrationScore::query()->where('event_id', $event->id)->where('user_id', $request->user()->id)->first();

        return Inertia::render('Judge/Score', [
            'teams' => $teams->map(function (Team $t) use ($mine, $clauses) {
                $reddest = $t->ratings->where('colour', 'red')->first() ?? $t->ratings->where('colour', 'amber')->first();

                return [
                    'id' => $t->id,
                    'number' => $t->number,
                    'label' => $t->label(),
                    'stream' => $t->stream,
                    'reddest' => $reddest ? ($clauses[$reddest->clause] ?? $reddest->clause) : null,
                    'deck' => Deck::full($t),
                    'score' => isset($mine[$t->id]) ? ['criteria' => $mine[$t->id]->criteria, 'comment' => $mine[$t->id]->comment, 'total' => $mine[$t->id]->total] : null,
                ];
            }),
            'calibration' => [
                'deck' => Judging::calibrationDeck(),
                'score' => $calibration ? ['criteria' => $calibration->criteria, 'total' => $calibration->total] : null,
                // The panel's spread shows only once this judge has scored, so nobody anchors on the others.
                'spread' => $calibration ? Judging::spread(Judging::calibrationScores($event)->pluck('criteria'), $criteria) : null,
                'judges' => $calibration ? Judging::calibrationScores($event)->count() : null,
                'threshold' => (int) $event->setting('spread_alert', 2),
            ],
            'criteria' => collect($criteria)->map(fn ($c, $k) => ['key' => $k, 'label' => $c['label'], 'weight' => $c['weight']])->values(),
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

        Audit::record('score.save', 'team '.$score->team?->number, ['total' => (float) $score->total]);
        $far = Judging::alerts(Score::query()->where('team_id', $score->team_id)->pluck('criteria'), $criteria);
        if ($far) {
            Alerts::raise('spread', 'spread:'.$score->team_id.':'.implode(',', array_column($far, 'key')),
                'Team '.$score->team?->number.': judges far apart',
                'Scores differ by '.$event->setting('spread_alert', 2).' or more on '.implode(', ', array_column($far, 'label')).'. Worth a word before results.', '/admin/results');
        }

        return back()->with('success', 'Score saved: '.rtrim(rtrim(number_format($score->total, 1), '0'), '.').' / 100.');
    }

    /** The practice deck: scored like a team, kept apart, never in results. */
    public function calibrate(Request $request): RedirectResponse
    {
        $event = Event::current();
        $criteria = $event->setting('criteria');
        $rules = [];
        foreach (array_keys($criteria) as $k) {
            $rules["criteria.$k"] = ['required', 'integer', 'between:1,5'];
        }
        $data = $request->validate($rules, ['criteria.*.required' => 'Score every criterion.']);
        $scores = array_map('intval', array_intersect_key($data['criteria'], $criteria));
        CalibrationScore::updateOrCreate(
            ['event_id' => $event->id, 'user_id' => $request->user()->id],
            ['criteria' => $scores, 'total' => Score::weightedTotal($scores, $criteria)],
        );

        return back()->with('success', 'Practice score saved. Compare it with the panel below.');
    }
}
