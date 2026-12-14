<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\Plans;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The organisation's plan, what it uses of it, and the other plans (ROADMAP-V5 Part C, DECISIONS 131). Organisers
 * and the Safeguarding Lead only.
 */
class BillingController extends Controller
{
    public function show(): Response
    {
        $org = Event::current()->organisation;
        $plan = Plans::of($org);
        $year = (int) now()->format('Y');
        $biggest = $org->events()->get()->map(fn (Event $e) => (int) $e->setting('capacity.teens', 0))->max() ?? 0;

        return Inertia::render('Admin/Billing', [
            'organisation' => $org->name,
            'plan' => [
                'id' => $plan['id'],
                'name' => $plan['name'],
                'chosen' => $plan['chosen'],
                'chosenName' => Plans::all()[$plan['chosen']]['name'],
                'lapsed' => $plan['lapsed'],
                'period' => $plan['period'],
                'paidUntil' => $plan['paid_until']?->toDateString(),
                'limits' => $plan['limits'],
            ],
            'usage' => [
                'live' => Plans::liveEvents($org),
                'year' => $year,
                'thisYear' => Plans::eventsInYear($org, $year),
                'biggest' => $biggest,
            ],
            'plans' => array_values(array_map(fn ($p) => [
                'id' => $p['id'], 'name' => $p['name'], 'tagline' => $p['tagline'], 'monthly' => $p['monthly'], 'yearly' => $p['yearly'],
                'lines' => $p['lines'], 'highlight' => $p['highlight'] ?? false,
            ], Plans::all())),
            'salesEmail' => config('hatua.sales_email'),
        ]);
    }
}
