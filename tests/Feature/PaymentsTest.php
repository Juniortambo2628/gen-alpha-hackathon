<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Organisation;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentReceipt;
use App\Notifications\PlanEnding;
use App\Notifications\StaffAlert;
use App\Services\Billing;
use App\Services\EventBuilder;
use App\Services\EventTemplates;
use App\Services\Plans;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Paying for a plan through Paystack (ROADMAP-V5 C2, DECISIONS 132). Paystack itself is faked. */
class PaymentsTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'sk_test_hatua_example_key';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        config(['services.paystack.secret_key' => self::KEY, 'services.paystack.base_url' => 'https://api.paystack.co', 'services.paystack.currency' => 'KES']);
        Notification::fake();
    }

    /** A school on $plan with one event, and its organiser. */
    private function school(string $plan = 'starter'): array
    {
        $org = Organisation::create(['name' => 'Sample Academy', 'slug' => 'sample-academy', 'plan' => $plan]);
        $event = EventBuilder::create($org, [
            'name' => 'Day 1', 'slug' => 'day-1', 'date' => now()->addMonth()->toDateString(), 'start_time' => '09:00', 'end_time' => '15:00',
            'online' => false, 'venue' => 'Main hall', 'part_of' => '', 'audience' => 'school', 'participants' => 50, 'teams' => 10,
            'contact_email' => 'events@sample.ac.ke', 'contact_phone' => '',
        ], EventTemplates::settings('school_day'));
        $user = User::factory()->create(['email' => 'head@sample.ac.ke', 'email_verified_at' => now(), 'role' => null]);
        $user->giveRole('organiser', $event);

        return [$org, $event, $user];
    }

    private function as(User $user, Event $event)
    {
        return $this->actingAs($user)->withSession([Event::SESSION_KEY => $event->id, 'auth.password_confirmed_at' => time()]);
    }

    /** Paystack's answers: a payment page, and $verify for every check. */
    private function paystack(array $verify = []): void
    {
        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/abc123', 'reference' => 'x']]),
            'api.paystack.co/transaction/verify/*' => Http::response(['status' => true, 'data' => $verify]),
        ]);
    }

    private function paid(Payment $p, array $over = []): array
    {
        return array_merge(['status' => 'success', 'reference' => $p->reference, 'amount' => $p->amount, 'currency' => 'KES', 'channel' => 'mobile_money', 'paid_at' => now()->toIso8601String()], $over);
    }

    private function hook(array $body, ?string $key = self::KEY)
    {
        $json = json_encode($body);

        return $this->call('POST', '/paystack/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $key ? hash_hmac('sha512', $json, $key) : 'nope',
        ], $json);
    }

    public function test_checkout_starts_a_payment_at_the_plans_price_and_sends_the_organiser_to_paystack(): void
    {
        [$org, $event, $user] = $this->school();
        $this->paystack();

        $this->as($user, $event)->post('/admin/billing/checkout', ['plan' => 'school', 'period' => 'yearly'])
            ->assertRedirect('https://checkout.paystack.com/abc123');

        $payment = Payment::sole();
        $this->assertSame(['school', 'yearly', 4000000, 'KES', 'pending', 'head@sample.ac.ke'], [$payment->plan, $payment->period, $payment->amount, $payment->currency, $payment->status, $payment->email]);
        $this->assertSame('head@sample.ac.ke', $org->fresh()->billing_email);
        $this->assertSame('starter', $org->fresh()->plan, 'Nothing changes until Paystack says paid.');
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://api.paystack.co/transaction/initialize'
            && $r->hasHeader('Authorization', 'Bearer '.self::KEY)
            && $r['amount'] === 4000000 && $r['currency'] === 'KES' && $r['reference'] === $payment->reference
            && $r['callback_url'] === route('admin.billing.return'));
    }

    public function test_what_cannot_be_paid_for_is_refused(): void
    {
        [$org, $event, $user] = $this->school();
        $this->paystack();

        // Starter is free, Enterprise is agreed, Network has no yearly price.
        foreach ([['starter', 'monthly'], ['enterprise', 'monthly'], ['network', 'yearly']] as [$plan, $period]) {
            $this->as($user, $event)->from('/admin/billing')->post('/admin/billing/checkout', compact('plan', 'period'))
                ->assertRedirect('/admin/billing')->assertSessionHas('error');
        }
        $this->as($user, $event)->post('/admin/billing/checkout', ['plan' => 'school', 'period' => 'weekly'])->assertSessionHasErrors('period');

        // An organisation on Enterprise does not pay here.
        $org->update(['plan' => 'enterprise']);
        $this->as($user, $event)->from('/admin/billing')->post('/admin/billing/checkout', ['plan' => 'school', 'period' => 'monthly'])->assertSessionHas('error');

        // Without a key, nobody pays here.
        $org->update(['plan' => 'starter']);
        config(['services.paystack.secret_key' => null]);
        $this->as($user, $event)->from('/admin/billing')->post('/admin/billing/checkout', ['plan' => 'school', 'period' => 'monthly'])
            ->assertSessionHas('error', 'Paying here is not switched on yet: write to us and we will set your plan.');

        $this->assertSame(0, Payment::count());
        Http::assertNothingSent();

        // Only organisers.
        $judge = User::factory()->create(['email_verified_at' => now(), 'role' => null]);
        $judge->giveRole('judge', $event);
        $this->as($judge, $event)->post('/admin/billing/checkout', ['plan' => 'school', 'period' => 'monthly'])->assertForbidden();
    }

    public function test_coming_back_checks_with_paystack_sets_the_plan_once_and_sends_a_receipt(): void
    {
        [$org, $event, $user] = $this->school();
        $payment = Payment::create(['organisation_id' => $org->id, 'user_id' => $user->id, 'reference' => 'hatua-ref-1', 'plan' => 'school', 'period' => 'monthly',
            'amount' => 400000, 'currency' => 'KES', 'email' => 'head@sample.ac.ke', 'status' => 'pending']);
        $this->paystack($this->paid($payment));
        $this->travelTo(now()->setDate(2027, 1, 31)->setTime(10, 0));

        $this->as($user, $event)->get('/admin/billing/return?reference=hatua-ref-1&trxref=hatua-ref-1')
            ->assertRedirect('/admin/billing')->assertSessionHas('success');

        $org->refresh();
        $this->assertSame(['school', 'monthly', '2027-02-28'], [$org->plan, $org->plan_period, $org->plan_paid_until->toDateString()]);
        $payment->refresh();
        $this->assertSame(['paid', 'mobile_money', 'HAT-2027-'.str_pad((string) $payment->id, 5, '0', STR_PAD_LEFT)], [$payment->status, $payment->channel, $payment->receipt_number]);
        Notification::assertSentOnDemand(PaymentReceipt::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'head@sample.ac.ke' && $n->payment->is($payment));

        // Coming back again, or the webhook after it, changes nothing more.
        $this->as($user, $event)->get('/admin/billing/return?reference=hatua-ref-1')->assertRedirect('/admin/billing');
        $this->hook(['event' => 'charge.success', 'data' => $this->paid($payment)])->assertOk();
        $this->assertSame('2027-02-28', $org->fresh()->plan_paid_until->toDateString());
        Notification::assertSentOnDemandTimes(PaymentReceipt::class, 1);

        // Billing lists paid payments only.
        Payment::create(['organisation_id' => $org->id, 'reference' => 'hatua-ref-2', 'plan' => 'school', 'period' => 'yearly',
            'amount' => 4000000, 'currency' => 'KES', 'email' => 'head@sample.ac.ke', 'status' => 'failed']);
        $this->as($user, $event)->get('/admin/billing')->assertInertia(fn ($p) => $p->has('payments', 1)
            ->where('payments.0.receipt', $payment->receipt_number)->where('payments.0.amount', 'KES 4,000'));
    }

    public function test_an_unpaid_or_wrong_payment_changes_nothing(): void
    {
        [$org, $event, $user] = $this->school();
        $make = fn ($ref) => Payment::create(['organisation_id' => $org->id, 'reference' => $ref, 'plan' => 'school', 'period' => 'yearly',
            'amount' => 4000000, 'currency' => 'KES', 'email' => 'head@sample.ac.ke', 'status' => 'pending']);

        $failed = $make('hatua-failed');
        $this->paystack($this->paid($failed, ['status' => 'failed']));
        $this->as($user, $event)->get('/admin/billing/return?reference=hatua-failed')->assertSessionHas('error');
        $this->assertSame('failed', $failed->fresh()->status);

        // Paid, but less than the price, or in another currency.
        foreach ([['amount' => 400000], ['currency' => 'NGN']] as $i => $wrong) {
            $p = $make("hatua-wrong-$i");
            $this->hook(['event' => 'charge.success', 'data' => $this->paid($p, $wrong)])->assertOk();
            $this->assertSame('mismatch', $p->fresh()->status);
        }

        // Someone else's payment is not looked up from this organisation.
        [$other] = [Organisation::create(['name' => 'Other', 'slug' => 'other'])];
        Payment::create(['organisation_id' => $other->id, 'reference' => 'hatua-theirs', 'plan' => 'school', 'period' => 'yearly',
            'amount' => 4000000, 'currency' => 'KES', 'email' => 'x@other.org', 'status' => 'pending']);
        $this->as($user, $event)->get('/admin/billing/return?reference=hatua-theirs')->assertSessionHas('error');
        $this->assertSame('pending', Payment::where('reference', 'hatua-theirs')->value('status'));

        $this->assertSame(['starter', null], [$org->fresh()->plan, $org->fresh()->plan_paid_until]);
        Notification::assertSentOnDemandTimes(PaymentReceipt::class, 0);
        // Those who run the site are told of the wrong ones; the school's organiser is not.
        Notification::assertSentTo(User::withRole('organiser', Organisation::default()->homeEvent())->first(), StaffAlert::class, fn ($n) => $n->kind === 'billing');
        Notification::assertNotSentTo($user, StaffAlert::class);
    }

    public function test_the_webhook_needs_paystacks_signature_and_a_renewal_adds_on_to_the_end(): void
    {
        [$org] = $this->school('school');
        $org->forceFill(['plan_period' => 'monthly', 'plan_paid_until' => now()->addDays(5)->startOfDay(), 'plan_reminded_at' => now()])->save();
        $end = $org->plan_paid_until->copy();
        $p = Payment::create(['organisation_id' => $org->id, 'reference' => 'hatua-renew', 'plan' => 'school', 'period' => 'yearly',
            'amount' => 4000000, 'currency' => 'KES', 'email' => 'head@sample.ac.ke', 'status' => 'pending']);
        $body = ['event' => 'charge.success', 'data' => $this->paid($p)];

        $this->hook($body, 'sk_test_someone_else')->assertStatus(401);
        $this->hook($body, null)->assertStatus(401);
        $this->assertSame('pending', $p->fresh()->status);

        $this->hook(['event' => 'transfer.success', 'data' => $this->paid($p)])->assertOk();
        $this->assertSame('pending', $p->fresh()->status, 'Only charge.success settles a payment.');

        $this->hook($body)->assertOk();
        $org->refresh();
        $this->assertSame([$end->copy()->addYear()->toDateString(), 'yearly', null], [$org->plan_paid_until->toDateString(), $org->plan_period, $org->plan_reminded_at]);

        // Paying again after the plan ran out starts today, not at the old end.
        $org->forceFill(['plan_paid_until' => now()->subDays(3)])->save();
        $late = Payment::create(['organisation_id' => $org->id, 'reference' => 'hatua-late', 'plan' => 'school', 'period' => 'monthly',
            'amount' => 400000, 'currency' => 'KES', 'email' => 'head@sample.ac.ke', 'status' => 'pending']);
        $this->hook(['event' => 'charge.success', 'data' => $this->paid($late)])->assertOk();
        $this->assertSame(now()->addMonthNoOverflow()->toDateString(), $org->fresh()->plan_paid_until->toDateString());

        // Changing plan starts today, not at the end of the old one.
        $up = Payment::create(['organisation_id' => $org->id, 'reference' => 'hatua-up', 'plan' => 'network', 'period' => 'monthly',
            'amount' => 1500000, 'currency' => 'KES', 'email' => 'head@sample.ac.ke', 'status' => 'pending']);
        $this->hook(['event' => 'charge.success', 'data' => $this->paid($up)])->assertOk();
        $this->assertSame(['network', now()->addMonthNoOverflow()->toDateString()], [$org->fresh()->plan, $org->fresh()->plan_paid_until->toDateString()]);
    }

    private function payment(Organisation $org, string $ref, string $plan, string $period = 'monthly', array $over = []): Payment
    {
        return Payment::create(array_merge(['organisation_id' => $org->id, 'reference' => $ref, 'plan' => $plan, 'period' => $period,
            'amount' => Billing::price($plan, $period), 'currency' => 'KES', 'email' => 'head@sample.ac.ke', 'status' => 'pending'], $over));
    }

    private function pay(Organisation $org, string $ref, string $plan, string $period = 'monthly'): Payment
    {
        $p = $this->payment($org, $ref, $plan, $period);
        $this->hook(['event' => 'charge.success', 'data' => $this->paid($p)])->assertOk();

        return $p->refresh();
    }

    private function planOf(Organisation $org): array
    {
        $plan = Plans::of($org->refresh());

        return [$plan['id'], $plan['paid_until']?->toDateString()];
    }

    /** DECISIONS 134: Paystack may first say failed or abandoned, then paid. */
    public function test_a_payment_that_failed_first_still_counts_when_it_goes_through(): void
    {
        [$org, $event, $user] = $this->school();
        $p = $this->payment($org, 'hatua-slow', 'school', over: ['status' => 'failed']);
        $this->hook(['event' => 'charge.success', 'data' => $this->paid($p)])->assertOk();
        $this->assertSame('paid', $p->fresh()->status);
        $this->assertSame('school', $org->fresh()->plan);

        // The page they come back to asks again, too.
        $again = $this->payment($org, 'hatua-slow-2', 'school', over: ['status' => 'failed']);
        $this->paystack($this->paid($again));
        $this->as($user, $event)->get('/admin/billing/return?reference=hatua-slow-2')->assertSessionHas('success');
        $this->assertSame('paid', $again->fresh()->status);
        // In the school's own audit log, not the site's.
        $this->assertSame([$event->id], AuditLog::where('action', 'organisation.paid')->pluck('event_id')->unique()->values()->all());
    }

    public function test_a_smaller_plan_bought_early_waits_for_the_bigger_one_to_end(): void
    {
        $this->travelTo(now()->setDate(2027, 3, 1)->setTime(10, 0));
        [$org, $event, $user] = $this->school();
        $org->forceFill(['billing_email' => 'head@sample.ac.ke'])->save();
        $this->pay($org, 'n1', 'network');
        $this->travelTo(now()->setDate(2027, 3, 7));
        $p = $this->pay($org, 's1', 'school');

        $this->assertSame(['network', '2027-04-01'], $this->planOf($org));
        $this->assertSame('2027-05-01', $p->covers_until->toDateString());
        $this->as($user, $event)->get('/admin/billing')->assertInertia(fn ($i) => $i->where('upNext', [['plan' => 'school', 'name' => 'School', 'from' => '2027-04-01', 'until' => '2027-05-01']]));

        // Both can be made longer; the smaller one still follows.
        $this->assertSame('2027-06-01', $this->pay($org, 's2', 'school')->covers_until->toDateString());
        $this->assertSame('2027-05-01', $this->pay($org, 'n2', 'network')->covers_until->toDateString());
        $this->assertSame([1, ['network', '2027-05-01']], [$org->planQueue()->count(), $this->planOf($org)]);

        // The reminder says what comes next, and does not threaten Starter.
        $this->travelTo(now()->setDate(2027, 4, 28));
        $this->artisan('hatua:plan-reminders')->assertSuccessful();
        Notification::assertSentOnDemand(PlanEnding::class, fn ($n, $c, $to) => str_contains($text = implode(' ', $n->toMail($to)->introLines), 'Your School plan, already paid for, starts then') && ! str_contains($text, 'Starter'));

        // It starts by itself, and only then can Starter's limits come.
        $this->travelTo(now()->setDate(2027, 5, 2));
        $this->assertSame(['school', '2027-07-01'], $this->planOf($org));
        $this->assertSame(0, $org->planQueue()->count());
        $this->travelTo(now()->setDate(2027, 7, 20));
        $this->assertSame('starter', $this->planOf($org)[0]);
    }

    public function test_a_bigger_plan_starts_now_and_the_rest_of_the_smaller_one_follows(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 1)->setTime(10, 0));
        [$org] = $this->school();
        $this->pay($org, 's1', 'school', 'yearly');
        $this->travelTo(now()->setDate(2027, 2, 1));
        $this->pay($org, 'n1', 'network');

        $this->assertSame(['network', '2027-03-01'], $this->planOf($org));
        $this->travelTo(now()->setDate(2027, 3, 2));
        $this->assertSame(['school', '2028-01-29'], $this->planOf($org), 'Eleven paid months left, 28 days later than before.');
    }

    public function test_a_full_refund_takes_back_the_time_it_bought_and_a_part_refund_only_tells_the_site(): void
    {
        $this->travelTo(now()->setDate(2027, 3, 1)->setTime(10, 0));
        [$org] = $this->school();
        $refund = fn (string $ref, mixed $amount) => $this->hook(['event' => 'refund.processed', 'data' => ['status' => 'processed', 'transaction_reference' => $ref, 'amount' => $amount]])->assertOk();
        $site = User::withRole('organiser', Organisation::default()->homeEvent())->first();
        $n1 = $this->pay($org, 'n1', 'network');
        $this->pay($org, 'n2', 'network');
        $s1 = $this->pay($org, 's1', 'school');
        $this->assertSame(['network', '2027-05-01'], $this->planOf($org));

        // A part, or an amount we cannot read: the plan stays, and the site's organisers look at it.
        $refund('n2', 100);
        $refund('n2', null);
        $this->assertSame(['network', '2027-05-01'], $this->planOf($org));
        $this->assertSame('paid', Payment::where('reference', 'n2')->value('status'));
        Notification::assertSentTo($site, StaffAlert::class, fn ($n) => str_contains($n->title, 'partly refunded'));

        // All of it, once, as text or a number.
        $refund('n2', '1500000');
        $refund('n2', '1500000');
        $this->assertSame(['network', '2027-04-01'], $this->planOf($org));
        $this->assertSame('refunded', Payment::where('reference', 'n2')->value('status'));

        // The plan that runs: the one that waits starts today.
        $this->travelTo(now()->setDate(2027, 3, 11));
        $refund('n1', $n1->amount);
        $this->assertSame('school', $this->planOf($org)[0]);
        $this->assertSame(now()->addSeconds($s1->seconds)->toDateString(), $this->planOf($org)[1]);

        // The last one: back on Starter at once, with no grace days.
        $refund('s1', $s1->amount);
        $this->assertSame(['starter', null], $this->planOf($org));
        $refund('nobody', 100);

        // A dispute changes nothing by itself.
        $n3 = $this->pay($org, 'n3', 'network');
        $this->hook(['event' => 'charge.dispute.create', 'data' => ['transaction' => ['reference' => 'n3']]])->assertOk();
        $this->assertSame(['paid', 'network'], [$n3->fresh()->status, $this->planOf($org)[0]]);
        Notification::assertSentTo($site, StaffAlert::class, fn ($n) => str_contains($n->title, 'disputed'));
    }

    public function test_the_daily_check_settles_payments_whose_word_never_came(): void
    {
        [$org] = $this->school();
        $missed = $this->payment($org, 'hatua-missed', 'school', over: ['status' => 'failed']);
        $never = $this->payment($org, 'hatua-never', 'school');
        $old = $this->payment($org, 'hatua-old', 'school');
        $old->forceFill(['created_at' => now()->subDays(20)])->save();
        $this->travel(1)->hours();
        $this->payment($org, 'hatua-just-now', 'school');
        $back = $this->payment($org, 'hatua-back', 'network', over: ['status' => 'paid', 'paid_at' => now(), 'seconds' => 100, 'created_at' => now()->subDay()]);
        $back->forceFill(['created_at' => now()->subDay()])->save();
        Http::fake([
            '*/verify/hatua-missed' => Http::response(['status' => true, 'data' => $this->paid($missed)]),
            '*/verify/hatua-back' => Http::response(['status' => true, 'data' => $this->paid($back, ['status' => 'reversed'])]),
            '*/verify/*' => Http::response(['status' => false, 'message' => 'Transaction reference not found'], 404),
        ]);

        $this->artisan('hatua:reconcile-payments')->expectsOutput('Checked 3: 1 settled, 1 reversed, 1 without an answer.')->assertSuccessful();
        $this->assertSame(['paid', 'pending', 'refunded', 'school'], [$missed->fresh()->status, $never->fresh()->status, $back->fresh()->status, $org->fresh()->plan]);

        config(['services.paystack.secret_key' => null]);
        $this->artisan('hatua:reconcile-payments')->expectsOutput('Paystack is not set up: nothing to check.')->assertSuccessful();
    }

    public function test_paystack_not_answering_is_a_message_and_not_a_crash(): void
    {
        [, $event, $user] = $this->school();
        Http::fake(fn () => throw new ConnectionException('timed out'));
        $this->as($user, $event)->from('/admin/billing')->post('/admin/billing/checkout', ['plan' => 'school', 'period' => 'monthly'])
            ->assertRedirect('/admin/billing')->assertSessionHas('error');
    }

    public function test_a_week_before_the_end_the_organisation_is_reminded_once(): void
    {
        [$org] = $this->school('school');
        $org->forceFill(['billing_email' => 'bursar@sample.ac.ke', 'plan_period' => 'monthly', 'plan_paid_until' => now()->addDays(10)])->save();
        $enterprise = Organisation::create(['name' => 'Big', 'slug' => 'big', 'plan' => 'enterprise', 'billing_email' => 'a@big.org', 'plan_paid_until' => now()->addDays(3)]);

        $this->artisan('hatua:plan-reminders')->expectsOutput('Reminders sent: 0.')->assertSuccessful();
        $this->travel(4)->days();
        $this->artisan('hatua:plan-reminders')->expectsOutput('Reminders sent: 1.')->assertSuccessful();
        $this->artisan('hatua:plan-reminders')->expectsOutput('Reminders sent: 0.')->assertSuccessful();

        Notification::assertSentOnDemandTimes(PlanEnding::class, 1);
        Notification::assertSentOnDemand(PlanEnding::class, fn ($n, $c, $notifiable) => $notifiable->routes['mail'] === 'bursar@sample.ac.ke' && $n->organisation->is($org));
        $this->assertNull($enterprise->fresh()->plan_reminded_at);
    }

    public function test_the_billing_page_offers_paying_only_when_paystack_is_set_up(): void
    {
        [$org, $event, $user] = $this->school();
        $this->as($user, $event)->get('/admin/billing')->assertInertia(fn ($p) => $p
            ->where('payable.school.monthly', 400000)->where('payable.school.yearly', 4000000)
            ->where('payable.network.monthly', 1500000)->missing('payable.network.yearly')->missing('payable.starter')->missing('payable.enterprise')
            ->where('testMode', true)->where('currency', 'KES'));

        config(['services.paystack.secret_key' => null]);
        $this->as($user, $event)->get('/admin/billing')->assertInertia(fn ($p) => $p->where('payable', []));

        $org->update(['plan' => 'enterprise']);
        config(['services.paystack.secret_key' => self::KEY]);
        $this->as($user, $event)->get('/admin/billing')->assertInertia(fn ($p) => $p->where('payable', []));
    }
}
