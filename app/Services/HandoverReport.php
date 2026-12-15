<?php

namespace App\Services;

use App\Http\Controllers\Admin\LiveController;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Team;
use App\Support\DeckPdf;
use App\Support\Pdf;
use Barryvdh\DomPDF\PDF as Document;
use Illuminate\Support\Collection;
use ZipArchive;

/**
 * The hand-over report: what the teens said, by team, with no names.
 * Shared by the CSV, the PDF and the Lawyers Hub export.
 */
class HandoverReport
{
    private Event $event;

    private Collection $teams;

    public function __construct()
    {
        $this->event = Event::current();
        $this->teams = $this->event->teams()->with(['ratings', 'lines', 'scores'])->orderBy('number')->get();
    }

    public function data(): array
    {
        $clauses = $this->event->setting('clauses');
        $regs = $this->event->registrations()->get();
        $teens = $regs->where('role', 'teen')->where('status', 'checked_in');

        return [
            'event' => $this->event->publicFacts() + ['festival_long' => $this->event->setting('festival_long')],
            'generatedAt' => now()->format('j F Y, H:i'),
            'stats' => [
                'teens' => $teens->count(),
                'adults' => $regs->where('role', '!=', 'teen')->where('status', 'checked_in')->count(),
                'teams' => $this->teams->count(),
                'lines' => $this->teams->sum(fn (Team $t) => $t->lines->where('approved', true)->count()),
                'counties' => $teens->countBy('county')->sortDesc()->all(),
                'ages' => $teens->countBy('age')->sortKeys()->all(),
            ],
            'clauses' => collect($clauses)->map(function ($label, $key) {
                $ratings = $this->teams->flatMap(fn (Team $t) => $t->ratings->where('clause', $key)->map(fn ($r) => [
                    'team' => $t->label(), 'colour' => $r->colour, 'reason' => $r->reason,
                ]));

                return [
                    'label' => $label,
                    'green' => $ratings->where('colour', 'green')->count(),
                    'amber' => $ratings->where('colour', 'amber')->count(),
                    'red' => $ratings->where('colour', 'red')->count(),
                    'ratings' => $ratings->values()->all(),
                ];
            })->values()->all(),
            'lines' => $this->teams->flatMap(fn (Team $t) => $t->lines->where('approved', true)->map(fn ($l) => [
                'team' => $t->label(), 'text' => $l->text,
            ]))->values()->all(),
            'feedback' => Feedback::summary($this->event) + ['comments' => array_column(Feedback::comments($this->event, 'approved'), 'text'), 'scale' => config('workspace.feedback.scale')],
            // Ranked by final score for the shortlisted teams, then by deck score (Judging::standings).
            'results' => Judging::standings($this->event)->filter(fn ($r) => $r['deck'] !== null)
                ->map(fn ($r) => ['team' => $r['team']->label(), 'average' => $r['final'] ?? $r['deck'], 'deck' => $r['deck'], 'pitch' => $r['pitch'], 'shortlisted' => $r['shortlisted'], 'judges' => $r['deckJudges']])
                ->values()->all(),
        ];
    }

    public function csv(): string
    {
        $clauses = $this->event->setting('clauses');
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['team', 'stream', 'type', 'item', 'value', 'detail']);
        foreach ($this->teams as $t) {
            foreach ($t->ratings as $r) {
                fputcsv($out, ["Team {$t->number}", $t->stream, 'rating', $clauses[$r->clause] ?? $r->clause, $r->colour, $r->reason]);
            }
            foreach ($t->lines->where('approved', true) as $l) {
                fputcsv($out, ["Team {$t->number}", $t->stream, 'declaration_line', '', $l->text, '']);
            }
            foreach (['deck', 'pitch'] as $round) {
                $scores = $t->scores->where('round', $round);
                if ($scores->count()) {
                    fputcsv($out, ["Team {$t->number}", $t->stream, "judging_{$round}_average", '', round($scores->avg('total'), 1), $scores->count().' judges']);
                }
            }
        }
        rewind($out);

        return stream_get_contents($out);
    }

    public function pdf(): Document
    {
        return Pdf::view('pdf.handover', $this->data() + [
            'logos' => [
                'festival' => Pdf::image('brand/altf-2026.png'),
                'lawyershub' => Pdf::image('brand/lawyershub-logo.png'),
                'state' => Pdf::image('brand/state-department-children-services.png'),
            ],
        ]);
    }

    /** Registrations by code only: no names, phones or emails. */
    public static function registrationsCsv(): string
    {
        $regs = Event::current()->registrations()->with(['guardian', 'team', 'consentGrant'])->orderBy('code')->get();
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['code', 'role', 'status', 'age', 'county', 'joining', 'consent', 'day0_booked', 'photo', 'team', 'cleared', 'checked_in_at', 'consent_basis', 'consent_ref']);
        foreach ($regs as $r) {
            /** @var Registration $r */
            fputcsv($out, [
                $r->code, $r->role, $r->status, $r->age, $r->county, $r->joining_mode,
                $r->consentStatus(), $r->guardian ? ($r->guardian->day0_booked ? 'yes' : 'no') : '',
                $r->guardian?->photo_preference ?? ($r->no_photos ? 'no_photos' : null), $r->team?->number, $r->isTeen() ? '' : ($r->cleared ? 'yes' : 'no'),
                $r->checked_in_at?->toDateTimeString(),
                $r->consent_basis, $r->consentGrant?->code ?? $r->consent_ref,
            ]);
        }
        rewind($out);

        return stream_get_contents($out);
    }

    public function scoresCsv(): string
    {
        $criteria = [...array_keys($this->event->setting('criteria')), ...array_keys($this->event->setting('pitch_criteria', []))];
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['team', 'stream', 'round', 'judge', ...$criteria, 'total']);
        // Judges are numbered, not named, the same number across teams and rounds.
        $numbers = $this->teams->flatMap->scores->pluck('user_id')->unique()->values()->flip();
        foreach ($this->teams as $t) {
            foreach ($t->scores->sortBy('round')->values() as $s) {
                fputcsv($out, ["Team {$t->number}", $t->stream, $s->round, 'Judge '.($numbers[$s->user_id] + 1), ...array_map(fn ($k) => $s->criteria[$k] ?? '', $criteria), $s->total]);
            }
        }
        rewind($out);

        return stream_get_contents($out);
    }

    /** Builds the Lawyers Hub export as a zip file and returns its path (caller deletes it). */
    public function zip(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'genalpha-export-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('README.txt', $this->readme());
        $zip->addFromString('handover-report.pdf', $this->pdf()->output());
        $zip->addFromString('handover-report.csv', $this->csv());
        $zip->addFromString('registrations-codes-only.csv', self::registrationsCsv());
        $zip->addFromString('judging-scores.csv', $this->scoresCsv());
        $zip->addFromString('childrens-declaration-on-ai.pdf', LiveController::declarationDocument(Event::current())->output());
        $zip->addFromString('room-votes.csv', self::roomVotesCsv());
        $zip->addFromString('feedback.csv', self::feedbackCsv());
        $teams = $this->event->teams()->orderBy('number')->get();
        if ($teams->isNotEmpty()) {
            $zip->addFromString('pitch-decks.pdf', DeckPdf::output($teams));
            $zip->addFromString('pitch-decks.csv', self::decksCsv($teams));
        }
        $zip->close();

        return $path;
    }

    /** One row per answer box of every team's deck. */
    public static function decksCsv($teams): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['team', 'stream', 'step', 'box', 'answer', 'words', 'word_limit']);
        foreach ($teams as $team) {
            $tpl = Deck::template($team->stream);
            $answers = Deck::answers($team);
            foreach ($tpl['steps'] as $step) {
                foreach ($step['fields'] as $f) {
                    $value = $answers[$step['key']][$f['key']]['value'] ?? '';
                    fputcsv($out, [$team->number, $team->stream, $step['title'], $f['label'], self::cell(Deck::readable($f, $value)), in_array($f['kind'], Deck::JSON_KINDS, true) ? '' : Deck::words($value), $f['words'] ?? '']);
                }
            }
        }
        rewind($out);

        return stream_get_contents($out);
    }

    private function readme(): string
    {
        $e = $this->event;

        return implode("\n", [
            $e->setting('name').' - export for '.$e->organisation->name,
            $e->setting('festival_long').', '.$e->setting('date_label'),
            'Generated '.now()->format('j F Y, H:i T'),
            '',
            'handover-report.pdf           What the teens said: clause ratings with reasons, approved declaration lines, judging totals.',
            'handover-report.csv           The same, one row per rating, line or judging average.',
            'registrations-codes-only.csv  Every registration by code (T- teen, M- mentor, C- children officer or lawyer, J- judge). No names or contact details.',
            'pitch-decks.pdf               Every team\'s pitch deck, one slide per page, as the judges saw it.',
            'pitch-decks.csv               The same answers as text, one row per answer box, with word counts.',
            'judging-scores.csv            Each judge\'s criteria scores (1 to 5) and weighted total out of 100. Judges are numbered, not named.',
            'childrens-declaration-on-ai.pdf  The Toto Tech Fest Children\'s Declaration on AI: the lines the room voted highest, on one page.',
            'room-votes.csv                Declaration line votes, People\'s Choice votes and remixes, by team number only.',
            'feedback.csv                  Anonymous feedback: average and spread (1 to 5) per question, and the comments organisers approved.',
            '',
            'Names and guardian contacts are not in this export. Personal data is deleted on '.$e->setting('data_deletion_date').'.',
            '',
        ]);
    }

    /** Declaration line votes, People's Choice and remixes, by team code only. */
    public static function roomVotesCsv(): string
    {
        $event = Event::current();
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['kind', 'team', 'text', 'votes', 'builds_on', 'keep', 'add']);
        foreach (RoomVote::ranking($event) as $l) {
            fputcsv($out, ['declaration line', $l['team'], self::cell($l['text']), $l['votes'], '', '', '']);
        }
        foreach (RoomVote::peoplesTally($event) as $t) {
            fputcsv($out, ["people's choice", $t['team'], '', $t['votes'], '', '', '']);
        }
        foreach (RoomVote::allRemixes($event) as $r) {
            fputcsv($out, ['remix', $r['by'], '', '', $r['buildsOn'], self::cell($r['keep']), self::cell($r['add'])]);
        }
        rewind($out);

        return stream_get_contents($out);
    }

    /** Anonymous feedback: averages, how many chose each point of the scale, approved comments. */
    public static function feedbackCsv(): string
    {
        $event = Event::current();
        $sum = Feedback::summary($event);
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['kind', 'question', 'average', 'responses', '1', '2', '3', '4', '5', 'comment']);
        foreach ($sum['questions'] as $q) {
            fputcsv($out, ['question', $q['text'], $q['average'], $sum['count'], ...$q['spread'], '']);
        }
        foreach (Feedback::comments($event, 'approved') as $c) {
            fputcsv($out, ['comment', '', '', '', '', '', '', '', '', self::cell($c['text'])]);
        }
        rewind($out);

        return stream_get_contents($out);
    }

    /** Teen-written text in a CSV: a leading = + - @ would run as a spreadsheet formula, so it gets a quote. */
    public static function cell(?string $text): string
    {
        $text = (string) $text;

        return preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }
}
