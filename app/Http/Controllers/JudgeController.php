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
        $judge = $request->user();
        $teams = $event->teams()->with('ratings')->orderBy('number')->get();
        $mine = Score::query()->where('user_id', $judge->id)->get()->groupBy('round')->map->keyBy('team_id');
        $clauses = $event->setting('clauses');
        $deckCriteria = Judging::criteriaFor($event, $judge, 'deck');
        $calibration = CalibrationScore::query()->where('event_id', $event->id)->where('user_id', $judge->id)->first();
        $shape = fn ($c) => collect($c)->map(fn ($c, $k) => ['key' => $k, 'label' => $c['label'], 'weight' => $c['weight'], 'hint' => $c['hint'] ?? null])->values();
        $row = function (Team $t, string $round) use ($mine, $clauses) {
            $reddest = $t->ratings->where('colour', 'red')->first() ?? $t->ratings->where('colour', 'amber')->first();
            $score = $mine[$round][$t->id] ?? null;

            return [
                'id' => $t->id,
                'number' => $t->number,
                'label' => $t->label(),
                'stream' => $t->stream,
                'reddest' => $reddest ? ($clauses[$reddest->clause] ?? $reddest->clause) : null,
                'deck' => Deck::full($t),
                'score' => $score ? ['criteria' => $score->criteria, 'comment' => $score->comment, 'total' => $score->total] : null,
            ];
        };

        return Inertia::render('Judge/Score', [
            'lens' => Judging::panels($event)[$judge->judge_lens ?? ''] ?? null,
            'rounds' => [
                'deck' => [
                    'criteria' => $shape($deckCriteria),
                    'teams' => $teams->map(fn ($t) => $row($t, 'deck'))->values(),
                ],
                'pitch' => [
                    'criteria' => $shape(Judging::criteriaFor($event, $judge, 'pitch')),
                    'teams' => $teams->filter(fn ($t) => $t->shortlisted_at)->map(fn ($t) => $row($t, 'pitch'))->values(),
                ],
            ],
            'shortlist' => (int) $event->setting('shortlist', 5),
            // An event made from a template has no practice deck (DECISIONS 130): its steps are its own.
            'calibration' => ! Judging::calibrationOn($event) ? null : [
                'deck' => Judging::calibrationDeck(),
                'score' => $calibration ? ['criteria' => $calibration->criteria, 'total' => $calibration->total] : null,
                // The panel's spread shows only once this judge has scored, so nobody anchors on the others.
                'spread' => $calibration ? Judging::spread(Judging::calibrationScores($event)->pluck('criteria'), $event->setting('criteria')) : null,
                'judges' => $calibration ? Judging::calibrationScores($event)->count() : null,
                'threshold' => (int) $event->setting('spread_alert', 2),
            ],
            'pitchMinutes' => $event->setting('pitch_minutes', 3),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $event = Event::current();
        $round = $request->input('round') === 'pitch' ? 'pitch' : 'deck';
        $criteria = Judging::criteriaFor($event, $request->user(), $round);
        $rules = [
            'team_id' => ['required', Rule::exists('teams', 'id')->where('event_id', $event->id)],
            'comment' => ['nullable', 'string', 'max:280'],
        ];
        foreach (array_keys($criteria) as $k) {
            $rules["criteria.$k"] = ['required', 'integer', 'between:1,5'];
        }
        $data = $request->validate($rules, ['criteria.*.required' => 'Score every criterion.']);
        $team = Team::findOrFail($data['team_id']);
        // Only the shortlisted teams pitch.
        abort_if($round === 'pitch' && ! $team->shortlisted_at, 422, 'This team is not on the shortlist.');

        $scores = array_map('intval', array_intersect_key($data['criteria'], $criteria));
        $score = Score::updateOrCreate(
            ['team_id' => $team->id, 'user_id' => $request->user()->id, 'round' => $round],
            ['criteria' => $scores, 'total' => Score::weightedTotal($scores, $criteria), 'comment' => $data['comment'] ?? null],
        );

        Audit::record('score.save', 'team '.$team->number, ['total' => (float) $score->total, 'round' => $round]);
        $all = $event->setting($round === 'pitch' ? 'pitch_criteria' : 'criteria');
        $far = Judging::alerts(Score::query()->where('team_id', $team->id)->where('round', $round)->pluck('criteria'), $all);
        if ($far) {
            Alerts::raise('spread', 'spread:'.$round.':'.$team->id.':'.implode(',', array_column($far, 'key')),
                'Team '.$team->number.': judges far apart',
                'Scores differ by '.$event->setting('spread_alert', 2).' or more on '.implode(', ', array_column($far, 'label')).'. Worth a word before results.', '/admin/results');
        }

        return back()->with('success', 'Score saved: '.rtrim(rtrim(number_format($score->total, 1), '0'), '.').' / 100.');
    }

    /** The practice deck: scored like a team, kept apart, never in results. */
    public function calibrate(Request $request): RedirectResponse
    {
        $event = Event::current();
        abort_unless(Judging::calibrationOn($event), 404);
        $criteria = Judging::criteriaFor($event, $request->user(), 'deck');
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
