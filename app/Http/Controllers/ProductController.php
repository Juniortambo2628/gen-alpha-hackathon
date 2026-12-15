<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Hatua's own product page (ROADMAP-V5 D1, DECISIONS 127): what the platform is, the GenAlpha case study, the plans
 * and the questions people ask. Only on the Hatua site. There it is the front page on the site's own address;
 * an organisation's address, or a browser that opened an event's link, gets that event's home page as before.
 */
class ProductController extends Controller
{
    /** Whether this request's front page is the product page. */
    public static function here(Request $request): bool
    {
        return config('hatua.install') === 'hatua'
            && ! Event::withinOrganisation()
            && ! $request->session()->has(Event::SESSION_KEY);
    }

    public function show(): Response
    {
        abort_unless(config('hatua.install') === 'hatua', 404);

        return Inertia::render('Hatua/Home', [
            'plans' => array_map(fn (array $p) => [
                'id' => $p['id'],
                'name' => $p['name'],
                'monthly' => $p['monthly'] ?? null,
                'yearly' => $p['yearly'] ?? null,
                'tagline' => $p['tagline'],
                'lines' => $p['lines'],
                'highlight' => (bool) ($p['highlight'] ?? false),
            ], config('hatua.plans', [])),
            'plansNote' => config('hatua.plans_note'),
            'signup' => config('hatua.signup') ? '/start' : null, // DECISIONS 131
            'contact' => ($email = config('hatua.sales_email'))
                ? ['href' => 'mailto:'.$email.'?subject='.rawurlencode('A hackathon on Hatua'), 'label' => $email]
                : ['href' => 'https://okjtech.co.ke/#contact', 'label' => 'okjtech.co.ke'],
        ]);
    }
}
