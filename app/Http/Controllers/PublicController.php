<?php

namespace App\Http\Controllers;

use App\Models\Registration;
use App\Models\SiteContent;
use Inertia\Inertia;
use Inertia\Response;

class PublicController extends Controller
{
    public function home(): Response
    {
        return Inertia::render('Public/Home', ['content' => SiteContent::get('home')]);
    }

    public function how(): Response
    {
        return Inertia::render('Public/HowItWorks', ['content' => SiteContent::get('how')]);
    }

    public function parents(): Response
    {
        return Inertia::render('Public/Parents', ['content' => SiteContent::get('parents')]);
    }

    public function register(): Response
    {
        return Inertia::render('Public/Register', [
            'content' => SiteContent::get('register'),
            'roles' => collect(Registration::ROLES)->map(fn ($label, $value) => compact('value', 'label'))->values(),
        ]);
    }

    /** English or Kiswahili for this browser. Kiswahili only once an organiser has switched it on. */
    public function language(string $locale): \Illuminate\Http\RedirectResponse
    {
        abort_unless(in_array($locale, \App\Http\Middleware\SetLocale::LOCALES, true), 404);
        abort_if($locale === 'sw' && ! \App\Http\Middleware\SetLocale::kiswahiliOn(), 404);
        session(['locale' => $locale]);

        return back();
    }

    /** What happened to the teams' ideas: public, by team number only, once an organiser publishes it. */
    public function ideas(): Response
    {
        $event = \App\Models\Event::current();
        $published = \App\Services\IdeasPage::published($event);

        return Inertia::render('Public/Ideas', [
            'published' => $published,
            'teams' => $published ? \App\Services\IdeasPage::teams($event) : [],
            'declaration' => $published ? \App\Services\RoomVote::declaration($event) : [],
            'feedbackDate' => \Illuminate\Support\Carbon::parse($event->setting('feedback_date'))->format('j F Y'),
        ]);
    }
}
