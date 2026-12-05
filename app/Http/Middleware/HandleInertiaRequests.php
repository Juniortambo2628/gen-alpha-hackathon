<?php

namespace App\Http\Middleware;

use App\Models\Event;
use App\Models\SiteContent;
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
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'download' => fn () => $request->session()->get('download'), // a download that waited for the password
            ],
            'common' => fn () => $this->safe(fn () => SiteContent::get('common'), []),
            'event' => fn () => $this->safe(fn () => Event::current()->publicFacts(), []),
            'locale' => app()->getLocale(),
            'languages' => fn () => SetLocale::kiswahiliOn() ? ['en' => 'English', 'sw' => 'Kiswahili'] : null,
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
