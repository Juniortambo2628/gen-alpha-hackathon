<?php

namespace App\Services;

use App\Models\Organisation;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentReceipt;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Paying for a plan (ROADMAP-V5 C2, DECISIONS 132). An organiser picks a plan and a period on Billing; Paystack takes
 * the money; the return page or the webhook settles the payment, and the plan runs a month or a year longer. There
 * is no card kept on file and nothing renews by itself: a week before the end, the organisation gets a reminder,
 * and paying again adds the next period on to the end of this one.
 */
class Billing
{
    public const PERIODS = ['monthly', 'yearly'];

    /** What a plan costs for a period, in the currency's subunit; null when it cannot be paid for here. */
    public static function price(string $plan, string $period): ?int
    {
        $price = (Plans::all()[$plan] ?? [])[$period] ?? null;

        return in_array($period, self::PERIODS, true) && is_int($price) && $price > 0 ? $price * 100 : null;
    }

    /** Every plan and period that can be paid for here, e.g. ['school' => ['monthly' => 400000, 'yearly' => 4000000]]. */
    public static function prices(): array
    {
        $prices = [];
        foreach (Plans::all() as $id => $plan) {
            foreach (self::PERIODS as $period) {
                if ($amount = self::price($id, $period)) {
                    $prices[$id][$period] = $amount;
                }
            }
        }

        return $prices;
    }

    /** Why this organisation cannot pay for this plan, or null when it can. */
    public static function refusal(Organisation $org, string $plan, string $period): ?string
    {
        if (! Paystack::configured()) {
            return 'Paying here is not switched on yet: write to us and we will set your plan.';
        }
        if ($org->plan === 'enterprise') {
            return 'Your organisation is on Enterprise, agreed with us: write to us to change it.';
        }
        if (! self::price($plan, $period)) {
            return 'That plan cannot be paid for '.($period === 'yearly' ? 'by the year' : 'by the month').' here: write to us about it.';
        }

        return null;
    }

    /** Makes the pending payment and gives Paystack's page to send the organiser to. */
    public static function checkout(Organisation $org, User $user, string $plan, string $period, string $callback): string
    {
        $email = $org->billing_email ?: $user->email;
        $payment = Payment::create([
            'organisation_id' => $org->id,
            'user_id' => $user->id,
            'reference' => 'hatua-'.Str::lower(Str::random(20)),
            'plan' => $plan,
            'period' => $period,
            'amount' => self::price($plan, $period),
            'currency' => config('services.paystack.currency'),
            'email' => $email,
            'status' => Payment::PENDING,
        ]);
        if (! $org->billing_email) {
            $org->forceFill(['billing_email' => $email])->save();
        }
        Audit::record('organisation.checkout', $org->slug, ['plan' => $plan, 'period' => $period, 'reference' => $payment->reference]);

        return app(Paystack::class)->initialize($email, $payment->amount, $payment->reference, $callback, [
            'organisation' => $org->slug, 'plan' => $plan, 'period' => $period,
        ]);
    }

    /**
     * Settles a payment from what Paystack says of it (the verify answer, or a webhook's data): once only, and only
     * when Paystack says paid, in the amount and currency we asked for. Gives the payment as it now is.
     */
    public static function settle(string $reference, array $data): ?Payment
    {
        $settled = DB::transaction(function () use ($reference, $data) {
            $payment = Payment::where('reference', $reference)->lockForUpdate()->first();
            if (! $payment || $payment->status !== Payment::PENDING) {
                return [$payment, false];
            }

            $status = $data['status'] ?? null;
            if ($status !== 'success') {
                if (in_array($status, ['failed', 'abandoned', 'reversed'], true)) {
                    $payment->update(['status' => Payment::FAILED]);
                }

                return [$payment, false];
            }

            if ((int) ($data['amount'] ?? -1) !== $payment->amount || strtoupper((string) ($data['currency'] ?? '')) !== $payment->currency) {
                $payment->update(['status' => Payment::MISMATCH]);
                Audit::record('organisation.payment_mismatch', $payment->organisation->slug, ['reference' => $reference, 'amount' => (int) ($data['amount'] ?? 0)]);

                return [$payment, false];
            }

            $org = Organisation::whereKey($payment->organisation_id)->lockForUpdate()->first();
            // Paying again for the plan it is on adds on to the end; a new plan starts today.
            $from = $org->plan === $payment->plan && $org->plan_paid_until?->isFuture() ? $org->plan_paid_until->copy() : now();
            $until = $payment->period === 'yearly' ? $from->addYearNoOverflow() : $from->addMonthNoOverflow();

            $org->forceFill(['plan' => $payment->plan, 'plan_period' => $payment->period, 'plan_paid_until' => $until, 'plan_reminded_at' => null])->save();
            $payment->update([
                'status' => Payment::PAID,
                'paid_at' => now(),
                'channel' => mb_substr((string) ($data['channel'] ?? ''), 0, 24) ?: null,
                'covers_until' => $until,
                'receipt_number' => 'HAT-'.now()->format('Y').'-'.str_pad((string) $payment->id, 5, '0', STR_PAD_LEFT),
            ]);
            Audit::record('organisation.paid', $org->slug, ['plan' => $payment->plan, 'period' => $payment->period, 'until' => $until->toDateString(), 'reference' => $reference]);

            return [$payment, true];
        });

        [$payment, $fresh] = $settled;
        if ($fresh) {
            Notification::route('mail', $payment->email)->notify(new PaymentReceipt($payment));
        }

        return $payment;
    }

    /** Asks Paystack about a payment and settles it from the answer. */
    public static function confirm(string $reference): ?Payment
    {
        $payment = Payment::where('reference', $reference)->first();
        if (! $payment || $payment->status !== Payment::PENDING) {
            return $payment;
        }

        return self::settle($reference, app(Paystack::class)->verify($reference));
    }
}
