<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Payment;
use App\Services\Billing;
use App\Services\Paystack;
use App\Services\Plans;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The organisation's plan, what it uses of it, and the other plans (ROADMAP-V5 Part C, DECISIONS 131), and paying
 * for one through Paystack (C2, DECISIONS 132). Organisers and the Safeguarding Lead only.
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
            'upNext' => Billing::upNext($org),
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
            'payable' => Paystack::configured() && $org->plan !== 'enterprise' ? Billing::prices() : [],
            'currency' => config('services.paystack.currency'),
            'testMode' => Paystack::configured() && Paystack::testMode(),
            'payments' => $org->payments()->where('status', Payment::PAID)->latest('paid_at')->limit(24)->get()->map(fn (Payment $p) => [
                'receipt' => $p->receipt_number, 'paid' => $p->paid_at->toDateString(), 'plan' => Plans::all()[$p->plan]['name'] ?? $p->plan,
                'period' => $p->period, 'amount' => $p->money(), 'until' => $p->covers_until->toDateString(),
            ])->values(),
        ]);
    }

    /** Sends the organiser to Paystack to pay for a plan (ROADMAP-V5 C2, DECISIONS 132). */
    public function checkout(Request $request): SymfonyResponse
    {
        $data = $request->validate([
            'plan' => ['required', 'string', Rule::in(array_keys(Plans::all()))],
            'period' => ['required', Rule::in(Billing::PERIODS)],
        ]);
        $org = Event::current()->organisation;

        if ($no = Billing::refusal($org, $data['plan'], $data['period'])) {
            return back()->with('error', $no);
        }

        try {
            $url = Billing::checkout($org, $request->user(), $data['plan'], $data['period'], route('admin.billing.return'));
        } catch (RuntimeException $e) {
            report($e);

            return back()->with('error', 'Paystack could not start the payment just now. Nothing was charged: try again in a minute.');
        }

        return Inertia::location($url);
    }

    /** Where Paystack sends the organiser back: checks the payment with Paystack itself before believing it. */
    public function return(Request $request): RedirectResponse
    {
        $reference = (string) $request->query('reference', $request->query('trxref', ''));
        $payment = Payment::where('reference', $reference)->where('organisation_id', Event::current()->organisation_id)->first();
        if (! $payment) {
            return redirect()->route('admin.billing')->with('error', 'We do not know that payment. If money left your account, write to us with the Paystack reference.');
        }

        try {
            $payment = Billing::confirm($reference);
        } catch (RuntimeException $e) {
            report($e);

            return redirect()->route('admin.billing')->with('error', 'We could not check the payment with Paystack just now. If it went through, your plan changes within a few minutes.');
        }

        return redirect()->route('admin.billing')->with(...match ($payment->status) {
            Payment::PAID => ['success', 'Paid, thank you. The '.(Plans::all()[$payment->plan]['name'] ?? $payment->plan).' plan is paid until '.$payment->covers_until->format('j F Y').'; the receipt is on its way.'],
            Payment::PENDING => ['success', 'Paystack is still finishing the payment. Your plan changes as soon as it does.'],
            Payment::MISMATCH => ['error', 'The payment did not match the price, so your plan has not changed. We will look at it and write to you.'],
            Payment::REFUNDED => ['error', 'That payment was refunded.'],
            default => ['error', 'The payment did not go through, and nothing was charged. You can try again.'],
        });
    }
}
