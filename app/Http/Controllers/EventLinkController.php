<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Support\LinkPreview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * /e/{slug}/anything (ROADMAP-V5 B1, DECISIONS 118): opens that event in this browser, then goes on to /anything.
 * The pages keep their short addresses; the link is what names the event, so it is the link to share.
 */
class EventLinkController extends Controller
{
    public function __invoke(Request $request, string $slug, string $rest = ''): RedirectResponse|Response
    {
        $event = Event::query()->where('slug', $slug)->firstOrFail(); // choose() refuses another organisation's here
        // A draft is not found by anyone but its organisation's staff (DECISIONS 125).
        abort_unless($event->openableBy($request->user()), 404);
        Event::choose($event);
        if (LinkPreview::reader($request)) {
            // WhatsApp and the like keep no cookies: sent on, they would read the site's own event (DECISIONS 154).
            return response()->view('link-preview', ['preview' => LinkPreview::forLink($event, $rest)]);
        }
        // Only ever a path on this site: leading slashes are dropped, so "//elsewhere.example" cannot leave it.
        $path = '/'.ltrim(str_replace('\\', '/', $rest), '/');
        $query = $request->getQueryString();

        return redirect($path.($query ? "?{$query}" : ''));
    }
}
