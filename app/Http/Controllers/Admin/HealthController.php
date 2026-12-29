<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;
use Okjt\Kit\Health\Health;

/** System health for organisers (DECISIONS 86): the kit's checks and GenAlpha's, with counts and no names. */
class HealthController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('Admin/Health', ['report' => Health::run()]);
    }

    /** Sends a test email to the signed-in organiser's own address, never anyone else's. */
    public function testEmail(Request $request): RedirectResponse
    {
        $to = $request->user()->email;
        try {
            Mail::raw('This is a test from the '.Brand::defaults()['alt']." staff toolkit's System health page.\n\nIf you can read this, email to parents and staff works.",
                fn ($m) => $m->to($to)->subject(Brand::defaults()['alt'].': test email from System health'));
        } catch (\Throwable $e) {
            Log::warning('Health test email failed', ['error' => class_basename($e)]);

            return back()->with('error', 'The test email did not send: '.Health::short($e->getMessage()));
        }
        Audit::record('health.test_email', 'own address');

        return back()->with('success', 'Test email sent to your own address. Check your inbox (and spam).');
    }
}
