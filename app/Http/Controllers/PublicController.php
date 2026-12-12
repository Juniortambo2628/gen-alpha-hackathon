<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Models\Event;
use App\Models\Registration;
use App\Models\SiteContent;
use App\Services\IdeasPage;
use App\Services\RoomVote;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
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

    public function privacy(): Response
    {
        return Inertia::render('Public/Privacy', ['content' => SiteContent::get('privacy')]);
    }

    public function register(): Response
    {
        return Inertia::render('Public/Register', [
            'content' => SiteContent::get('register'),
            'open' => config('genalpha.public_signup'),
            'roles' => collect(Registration::ROLES)->map(fn ($label, $value) => compact('value', 'label'))->values(),
        ]);
    }

    /** English or Kiswahili for this browser. Kiswahili only once an organiser has switched it on. */
    public function language(string $locale): RedirectResponse
    {
        abort_unless(in_array($locale, SetLocale::LOCALES, true), 404);
        abort_if($locale === 'sw' && ! SetLocale::kiswahiliOn(), 404);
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
