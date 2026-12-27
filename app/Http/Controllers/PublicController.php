<?php

namespace App\Http\Controllers;

use App\Support\OrgProfile;
use App\Http\Middleware\SetLocale;
use App\Models\Event;
use App\Models\Registration;
use App\Models\SiteContent;
use App\Services\IdeasPage;
use App\Services\RoomVote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class PublicController extends Controller
{
    public function home(Request $request): Response
    {
        if (ProductController::here($request)) {
            return app(ProductController::class)->show();
        }

        return Inertia::render('Public/Home', ['content' => SiteContent::get('home')]);
    }

    public function how(): Response
    {
        return Inertia::render('Public/HowItWorks', ['content' => self::howContent(), 'challenge' => self::challenge()]);
    }

    /** The page's copy; for any event but the festival's, what the judges look for is its own criteria (DECISIONS 143). */
    private static function howContent(): array
    {
        $content = SiteContent::get('how');
        if (! OrgProfile::festival(Event::current()->organisation)) {
            $content['judges'] = collect(Event::current()->setting('criteria', []))
                ->map(fn ($c) => ['term' => $c['label'], 'text' => (string) ($c['hint'] ?? '')])->values()->all();
        }

        return $content;
    }

    /**
     * The event's own challenge (B3 stage 2): its tracks when there are several, its background and its resources.
     * Null when the organisers set none of these, so GenAlpha's page reads as it always has.
     */
    private static function challenge(): ?array
    {
        $event = \App\Models\Event::current();
        $tracks = $event->tracks();
        $background = trim((string) $event->setting('challenge_brief.background', ''));
        $resources = array_values((array) $event->setting('challenge_brief.resources', []));
        $own = OrgProfile::festival($event->organisation);
        if ($own && count($tracks) < 2 && $background === '' && $resources === []) {
            return null;
        }

        return [
            'tracks' => ! $own || count($tracks) > 1 ? array_map(fn ($t) => ['label' => $t['label'], 'question' => $t['question']], $tracks) : [],
            'background' => $background,
            'resources' => $resources,
        ];
    }

    public function parents(): Response
    {
        return Inertia::render('Public/Parents', ['content' => SiteContent::get('parents')]);
    }

    public function privacy(): Response
    {
        return Inertia::render('Public/Privacy', ['content' => SiteContent::get('privacy')]);
    }

    /** "A teen (13 to 17)", or "A student (11 to 17)" where the event takes younger ones (DECISIONS 144). */
    private static function participants(): string
    {
        [$min, $max] = Event::current()->ages();

        return ($min >= 13 ? 'A teen' : 'A student')." ({$min} to {$max})";
    }

    public function register(): Response
    {
        return Inertia::render('Public/Register', [
            'content' => SiteContent::get('register'),
            'open' => config('genalpha.public_signup'),
            'roles' => collect(['teen' => self::participants()] + Registration::ROLES)->map(fn ($label, $value) => compact('value', 'label'))->values(),
        ]);
    }

    /** The language for this browser. Kiswahili and French only once an organiser has switched each on. */
    public function language(string $locale): RedirectResponse
    {
        abort_unless(in_array($locale, SetLocale::LOCALES, true) && SetLocale::on($locale), 404);
        session(['locale' => $locale]);

        return back();
    }

    /** What happened to the teams' ideas: public, by team number only, once an organiser publishes it. */
    public function ideas(): Response
    {
        $event = Event::current();
        $published = IdeasPage::published($event);

        return Inertia::render('Public/Ideas', [
            'published' => $published,
            'teams' => $published ? IdeasPage::teams($event) : [],
            'declaration' => $published ? RoomVote::declaration($event) : [],
            'feedbackDate' => Carbon::parse($event->setting('feedback_date'))->format('j F Y'),
        ]);
    }
}
