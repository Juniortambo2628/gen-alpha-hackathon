<?php

namespace App\Services;

use App\Models\Organisation;
use App\Models\Payment;
use App\Models\PlanTime;
use App\Models\User;
use App\Notifications\PaymentReceipt;
use App\Support\Alerts;
use App\Support\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Paying for a plan (ROADMAP-V5 C2, DECISIONS 132). An organiser picks a plan and a period on Billing; Paystack takes
 * the money; the return page or the webhook settles the payment, and the plan runs a month or a year longer. There
 * is no card kept on file and nothing renews by itself: a week before the end, the organisation gets a reminder,
 * and paying again adds the next period on to the end of this one. Time paid for is never lost to a change of plan
 * (DECISIONS 134).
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
        Audit::forOrganisation($org, 'organisation.checkout', ['plan' => $plan, 'period' => $period, 'reference' => $payment->reference]);

        return app(Paystack::class)->initialize($email, $payment->amount, $payment->reference, $callback, [
            'organisation' => $org->slug, 'plan' => $plan, 'period' => $period,
        ]);
    }

    /**
     * Settles a payment from what Paystack says of it (the verify answer, or a webhook's data): once only, and only
     * when Paystack says paid, in the amount and currency we asked for. A payment first said to have failed still
     * settles when Paystack says paid later (DECISIONS 134). Gives the payment as it now is.
     */
    public static function settle(string $reference, array $data): ?Payment
    {
        [$payment, $outcome] = DB::transaction(function () use ($reference, $data) {
            $payment = Payment::where('reference', $reference)->lockForUpdate()->first();
            if (! $payment || ! in_array($payment->status, [Payment::PENDING, Payment::FAILED], true)) {
                return [$payment, null];
            }

            $status = $data['status'] ?? null;
            if ($status !== 'success') {
                if (in_array($status, ['failed', 'abandoned', 'reversed'], true)) {
                    $payment->update(['status' => Payment::FAILED]);
                }

                return [$payment, null];
            }

            $org = Organisation::whereKey($payment->organisation_id)->lockForUpdate()->first();
            if ((int) ($data['amount'] ?? -1) !== $payment->amount || strtoupper((string) ($data['currency'] ?? '')) !== $payment->currency) {
                $payment->update(['status' => Payment::MISMATCH]);
                Audit::forOrganisation($org, 'organisation.payment_mismatch', ['reference' => $reference, 'amount' => (int) ($data['amount'] ?? 0)]);

                return [$payment, 'mismatch'];
            }

            [$seconds, $until] = self::addTime($org, $payment->plan, $payment->period);
            $payment->update([
                'status' => Payment::PAID,
                'paid_at' => now(),
                'channel' => mb_substr((string) ($data['channel'] ?? ''), 0, 24) ?: null,
                'seconds' => $seconds,
                'covers_until' => $until,
                'receipt_number' => 'HAT-'.now()->format('Y').'-'.str_pad((string) $payment->id, 5, '0', STR_PAD_LEFT),
            ]);
            Audit::forOrganisation($org, 'organisation.paid', ['plan' => $payment->plan, 'period' => $payment->period, 'until' => $until->toDateString(), 'reference' => $reference]);

            return [$payment, 'paid'];
        });

        if ($outcome === 'paid') {
            Notification::route('mail', $payment->email)->notify(new PaymentReceipt($payment));
        }
        if ($outcome === 'mismatch') {
            self::tellOwner($payment, 'A payment does not match its price', 'Its plan has not changed. Check it in Paystack and write to them.');
        }

        return $payment;
    }

    /**
     * Adds a paid month or year (DECISIONS 134). No paid time is lost:
     * - the plan it is on: added on to the end;
     * - a bigger plan: starts now, and what is left of the smaller one follows it;
     * - a smaller plan: waits until the bigger one ends;
     * - nothing running: starts now.
     *
     * @return array{0: int, 1: Carbon} its length in seconds, and when it runs to
     */
    private static function addTime(Organisation $org, string $plan, string $period): array
    {
        self::advance($org);
        // Enterprise is agreed, with or without an end; any other plan runs while its paid time does.
        $running = $org->plan === 'enterprise' ? ! $org->plan_paid_until?->isPast() : (bool) $org->plan_paid_until?->isFuture();
        $length = fn (Carbon $from) => (int) $from->diffInSeconds($period === 'yearly' ? $from->copy()->addYearNoOverflow() : $from->copy()->addMonthNoOverflow());

        if ($running && $org->plan !== $plan && self::rank($plan) < self::rank($org->plan)) {
            $queue = $org->planQueue()->get();
            $end = ($org->plan_paid_until ?? now())->copy()->addSeconds((int) $queue->sum('seconds'));
            $seconds = $length($end);
            $same = $queue->firstWhere('plan', $plan);
            if ($same) {
                $same->update(['seconds' => $same->seconds + $seconds, 'period' => $period]);
                $end = ($org->plan_paid_until ?? now())->copy()->addSeconds((int) $queue->takeUntil(fn ($t) => $t->is($same))->sum('seconds') + $same->seconds - $seconds);
            } else {
                $org->planQueue()->create(['position' => ($queue->max('position') ?? 0) + 1, 'plan' => $plan, 'period' => $period, 'seconds' => $seconds]);
            }

            return [$seconds, $end->addSeconds($seconds)];
        }

        if ($running && $org->plan !== $plan) {
            $org->planQueue()->create([
                'position' => ($org->planQueue()->min('position') ?? 1) - 1,
                'plan' => $org->plan, 'period' => $org->plan_period, 'seconds' => (int) now()->diffInSeconds($org->plan_paid_until),
            ]);
        }
        $from = $running && $org->plan === $plan ? $org->plan_paid_until->copy() : now();
        $seconds = $length($from);
        $until = $from->copy()->addSeconds($seconds);
        $org->forceFill(['plan' => $plan, 'plan_period' => $period, 'plan_paid_until' => $until, 'plan_reminded_at' => null])->save();

        return [$seconds, $until];
    }

    /** Smaller plans first, as config/hatua.php lists them. */
    private static function rank(string $plan): int
    {
        return (int) array_search($plan, array_keys(Plans::all()), true);
    }

    /** Moves the organisation on to paid time that waited, once the plan before it has ended. */
    public static function advance(Organisation $org): void
    {
        if (! $org->plan_paid_until?->isPast() || ! $org->planQueue()->exists()) {
            return;
        }
        DB::transaction(function () use ($org) {
            $fresh = Organisation::whereKey($org->id)->lockForUpdate()->first();
            while ($fresh->plan_paid_until?->isPast() && ($next = $fresh->planQueue()->first())) {
                $fresh->forceFill([
                    'plan' => $next->plan, 'plan_period' => $next->period, 'plan_reminded_at' => null,
                    'plan_paid_until' => $fresh->plan_paid_until->copy()->addSeconds($next->seconds),
                ])->save();
                $next->delete();
                Audit::forOrganisation($fresh, 'organisation.plan_started', ['plan' => $fresh->plan, 'until' => $fresh->plan_paid_until->toDateString()]);
            }
            $org->setRawAttributes($fresh->getAttributes(), true);
        });
    }

    /** Paid time that waits, with the days it runs: for Billing and the reminder. */
    public static function upNext(Organisation $org): array
    {
        $from = $org->plan_paid_until?->copy();

        return $org->planQueue()->get()->map(function (PlanTime $t) use (&$from) {
            $starts = $from?->copy();
            $from = $from?->addSeconds($t->seconds);

            return ['plan' => $t->plan, 'name' => Plans::all()[$t->plan]['name'] ?? $t->plan, 'from' => $starts?->toDateString(), 'until' => $from?->toDateString()];
        })->all();
    }

    /**
     * A payment paid back (DECISIONS 134). All of it: the plan time it bought is taken back, first from the time that
     * waits, then from the plan that runs. A part of it, or an amount we cannot read: nothing changes by itself, and
     * the site's organisers are told.
     */
    public static function refund(string $reference, ?int $amount): ?Payment
    {
        [$payment, $full] = DB::transaction(function () use ($reference, $amount) {
            $payment = Payment::where('reference', $reference)->lockForUpdate()->first();
            if (! $payment || $payment->status !== Payment::PAID) {
                return [$payment, null];
            }
            $org = Organisation::whereKey($payment->organisation_id)->lockForUpdate()->first();
            if ($amount === null || $amount < $payment->amount) {
                Audit::forOrganisation($org, 'organisation.part_refund', ['reference' => $reference, 'amount' => (int) $amount]);

                return [$payment, false];
            }

            self::advance($org);
            $left = (int) $payment->seconds;
            foreach ($org->planQueue()->where('plan', $payment->plan)->get()->reverse() as $t) {
                $take = min($left, $t->seconds);
                $left -= $take;
                $t->seconds === $take ? $t->delete() : $t->update(['seconds' => $t->seconds - $take]);
            }
            if ($left > 0 && $org->plan === $payment->plan && $org->plan_paid_until?->isFuture()) {
                $until = $org->plan_paid_until->copy()->subSeconds($left);
                $over = ! $until->isFuture();
                $org->forceFill(['plan_paid_until' => $over ? now()->subSecond() : $until])->save();
                if ($over) {
                    self::advance($org);
                    if ($org->plan_paid_until->isPast()) {
                        $org->forceFill(['plan' => Plans::FREE, 'plan_period' => null, 'plan_paid_until' => null])->save();
                    }
                }
            }
            $payment->update(['status' => Payment::REFUNDED, 'refunded_at' => now()]);
            Audit::forOrganisation($org, 'organisation.refunded', ['plan' => $payment->plan, 'period' => $payment->period, 'reference' => $reference]);

            return [$payment, true];
        });

        if ($full === true) {
            self::tellOwner($payment, 'A plan payment was refunded', 'The plan time it bought has been taken back.');
        } elseif ($full === false) {
            self::tellOwner($payment, 'A plan payment was partly refunded', 'Its plan has not changed. Use hatua:plan if it should.');
        }

        return $payment;
    }

    /** The payer's bank asks for the money back: the plan stays until it is settled, and the site's organisers are told. */
    public static function disputed(string $reference): void
    {
        if ($payment = Payment::where('reference', $reference)->first()) {
            Audit::forOrganisation($payment->organisation, 'organisation.payment_disputed', ['reference' => $reference]);
            self::tellOwner($payment, 'A plan payment is disputed', 'Answer it in Paystack before its deadline.');
        }
    }

    private static function tellOwner(Payment $payment, string $title, string $message): void
    {
        Alerts::raise('billing', 'billing:'.Str::slug($title).':'.$payment->id, $title, "{$payment->organisation->name}, {$payment->reference}. {$message}", null, 'site');
    }

    /** Asks Paystack about a payment that is not settled and settles it from the answer. */
    public static function confirm(string $reference): ?Payment
    {
        $payment = Payment::where('reference', $reference)->first();
        if (! $payment || ! in_array($payment->status, [Payment::PENDING, Payment::FAILED], true)) {
            return $payment;
        }

        return self::settle($reference, app(Paystack::class)->verify($reference));
    }

    /**
     * Checks our payments against Paystack's (daily, DECISIONS 134), for word that never reached us: payments not
     * settled in the last two weeks, and paid ones of the last two months that Paystack has since reversed.
     *
     * @return array{checked: int, settled: int, reversed: int, unknown: int}
     */
    public static function reconcile(): array
    {
        $n = ['checked' => 0, 'settled' => 0, 'reversed' => 0, 'unknown' => 0];
        $payments = Payment::query()->where('created_at', '<', now()->subMinutes(15))->where(fn ($q) => $q
            ->where(fn ($w) => $w->whereIn('status', [Payment::PENDING, Payment::FAILED])->where('created_at', '>=', now()->subDays(14)))
            ->orWhere(fn ($w) => $w->where('status', Payment::PAID)->where('paid_at', '>=', now()->subDays(60))))
            ->orderBy('id')->get();
        foreach ($payments as $payment) {
            $n['checked']++;
            try {
                $data = app(Paystack::class)->verify($payment->reference);
                if ($payment->status === Payment::PAID) {
                    if (($data['status'] ?? null) === 'reversed') {
                        self::refund($payment->reference, $payment->amount);
                        $n['reversed']++;
                    }
                } elseif (self::settle($payment->reference, $data)?->status === Payment::PAID) {
                    $n['settled']++;
                }
            } catch (RuntimeException $e) {
                $n['unknown']++; // not paid at all, or Paystack did not answer: asked again tomorrow
                if ($e->getPrevious()) {
                    report($e);
                    break; // it is not answering, so neither will the rest
                }
            }
        }

        return $n;
    }
}
