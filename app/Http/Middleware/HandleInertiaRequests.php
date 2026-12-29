<?php

namespace App\Http\Middleware;

use App\Models\Event;
use App\Models\SiteContent;
use App\Services\RunOfShow;
use App\Services\WallStage;
use App\Support\Brand;
use App\Support\OrgProfile;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Throwable;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'name' => $user->name,
                    'role' => $user->role,
                    'canSeeNames' => $user->canSeeNames(),
                    'isOrganiser' => $user->isOrganiser(),
                    'runsSite' => $user->runsSite(),
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'download' => fn () => $request->session()->get('download'), // a download that waited for the password
            ],
            'common' => fn () => $this->safe(fn () => SiteContent::get('common'), []),
            'event' => fn () => $this->safe(fn () => Event::current()->publicFacts(), []),
            // Which event this page shows; every save sends it back (DECISIONS 118).
            'eventSlug' => fn () => $this->safe(fn () => Event::current()->slug, null),
            // A draft is open only to its organisation's staff (DECISIONS 125); the public pages say so.
            'eventDraft' => fn () => $this->safe(fn () => Event::current()->isDraft(), false),
            // The run of show on every organiser page's toolbar (ROADMAP-V5 A4); screens keep it fresh from /live/state.
            'liveClock' => fn () => $user?->isOrganiser() ? $this->safe(fn () => [
                'state' => RunOfShow::state($event = Event::current()),
                'phases' => array_map(fn ($p) => ['title' => $p['title'], 'minutes' => $p['minutes']], $event->phases()),
                'wall' => WallStage::controls($event),
            ], null) : null,
            // The organisation's brand (DECISIONS 121): logos and name; its colours are written into the page head.
            'brand' => fn () => collect(Brand::current())->except('css')->all(),
            // What the organisation says about itself (DECISIONS 122): footer, partners, who holds the data.
            'org' => fn () => $this->safe(fn () => OrgProfile::shared(), null),
            'locale' => app()->getLocale(),
            'languages' => fn () => SetLocale::languages(),
        ];
    }

    private function safe(callable $fn, mixed $fallback): mixed
    {
        try {
            return $fn();
        } catch (Throwable) {
            return $fallback;
        }
    }
}
