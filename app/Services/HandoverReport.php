<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Registration;
use App\Models\Team;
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
            'results' => $this->teams->filter(fn (Team $t) => $t->scores->count())
                ->map(fn (Team $t) => ['team' => $t->label(), 'average' => round($t->scores->avg('total'), 1), 'judges' => $t->scores->count()])
                ->sortByDesc('average')->values()->all(),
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
            if ($t->scores->count()) {
                fputcsv($out, ["Team {$t->number}", $t->stream, 'judging_average', '', round($t->scores->avg('total'), 1), $t->scores->count().' judges']);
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
        $regs = Event::current()->registrations()->with(['guardian', 'team'])->orderBy('code')->get();
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['code', 'role', 'status', 'age', 'county', 'joining', 'consent', 'day0_booked', 'photo', 'team', 'cleared', 'checked_in_at']);
        foreach ($regs as $r) {
            /** @var Registration $r */
            fputcsv($out, [
                $r->code, $r->role, $r->status, $r->age, $r->county, $r->joining_mode,
                $r->guardian?->consent_status, $r->guardian ? ($r->guardian->day0_booked ? 'yes' : 'no') : '',
                $r->guardian?->photo_preference, $r->team?->number, $r->isTeen() ? '' : ($r->cleared ? 'yes' : 'no'),
                $r->checked_in_at?->toDateTimeString(),
            ]);
        }
        rewind($out);

        return stream_get_contents($out);
    }

    public function scoresCsv(): string
    {
        $criteria = array_keys($this->event->setting('criteria'));
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['team', 'stream', 'judge', ...$criteria, 'total']);
        foreach ($this->teams as $t) {
            foreach ($t->scores->values() as $i => $s) {
                // Judges are numbered, not named.
                fputcsv($out, ["Team {$t->number}", $t->stream, 'Judge '.($i + 1), ...array_map(fn ($k) => $s->criteria[$k] ?? '', $criteria), $s->total]);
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
        $teams = $this->event->teams()->orderBy('number')->get();
        if ($teams->isNotEmpty()) {
            $zip->addFromString('pitch-decks.pdf', \App\Support\DeckPdf::output($teams));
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
            $tpl = \App\Services\Deck::template($team->stream);
            $answers = \App\Services\Deck::answers($team);
            foreach ($tpl['steps'] as $step) {
                foreach ($step['fields'] as $f) {
                    $value = $answers[$step['key']][$f['key']]['value'] ?? '';
                    fputcsv($out, [$team->number, $team->stream, $step['title'], $f['label'], $value, \App\Services\Deck::words($value), $f['words'] ?? '']);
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
            $e->setting('name').' - export for Lawyers Hub',
            $e->setting('festival_long').', '.$e->setting('date_label'),
            'Generated '.now()->format('j F Y, H:i T'),
            '',
            'handover-report.pdf           What the teens said: clause ratings with reasons, approved declaration lines, judging totals.',
            'handover-report.csv           The same, one row per rating, line or judging average.',
            'registrations-codes-only.csv  Every registration by code (T- teen, M- mentor, C- children officer or lawyer, J- judge). No names or contact details.',
            'pitch-decks.pdf               Every team\'s pitch deck, one slide per page, as the judges saw it.',
            'pitch-decks.csv               The same answers as text, one row per answer box, with word counts.',
            'judging-scores.csv            Each judge\'s criteria scores (1 to 5) and weighted total out of 100. Judges are numbered, not named.',
            '',
            'Names and guardian contacts are not in this export. Personal data is deleted on '.$e->setting('data_deletion_date').'.',
            '',
        ]);
    }
}
