<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Organisation;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentReceipt;
use App\Notifications\PlanEnding;
use App\Services\EventBuilder;
use App\Services\EventTemplates;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        Notification::assertNothingSent();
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
