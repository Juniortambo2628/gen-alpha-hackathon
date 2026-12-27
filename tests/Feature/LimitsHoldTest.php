<?php

namespace Tests\Feature;

use App\Models\ConsentToken;
use App\Models\Event;
use App\Models\Organisation;
use App\Models\OutboundMessage;
use App\Models\Registration;
use App\Models\User;
use App\Services\ConsentService;
use App\Services\EventBuilder;
use App\Services\EventTemplates;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Codes, one answer per consent link, and an email address that belongs to whoever confirms it (DECISIONS 141). */
class LimitsHoldTest extends TestCase
{
    use RefreshDatabase;

    private Event $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->home = Event::current();
    }

    private function teen(Event $event, array $more = []): Registration
    {
        return Registration::create(['event_id' => $event->id, 'role' => 'teen', 'status' => 'confirmed', 'first_name' => 'Example', 'age' => 14, 'joining_mode' => 'in_person', ...$more]);
    }

    private function otherEvent(): Event
    {
        $org = Organisation::create(['name' => 'Sample Academy', 'slug' => 'sample-academy', 'plan' => 'enterprise']);

        return EventBuilder::create($org, [
            'name' => 'Sample day', 'slug' => 'sample-day', 'date' => now()->addMonth()->toDateString(), 'start_time' => '09:00', 'end_time' => '15:00',
            'online' => false, 'venue' => 'Main hall', 'part_of' => '', 'audience' => 'school', 'participants' => 50, 'teams' => 10,
            'contact_email' => 'events@sample.ac.ke', 'contact_phone' => '',
        ], EventTemplates::settings('school_day'));
    }

    public function test_each_event_counts_its_own_codes(): void
    {
        $other = $this->otherEvent();
        $this->assertTrue(Registration::anyEvent()->where('event_id', $this->home->id)->where('code', 'T-0001')->exists());

        $this->assertSame('T-0001', $this->teen($other)->code);
        $this->assertSame('T-0002', $this->teen($other)->code);
        $this->assertSame('J-0001', $this->teen($other, ['role' => 'judge'])->code);
    }

    public function test_codes_go_on_past_9999_and_still_open_at_the_desk(): void
    {
        $this->teen($this->home, ['code' => 'T-9999']);
        $next = $this->teen($this->home);
        $this->assertSame('T-10000', $next->code);
        $this->assertSame('T-10001', $this->teen($this->home)->code);

        $organiser = User::query()->withRole(['organiser'])->first();
        $this->actingAs($organiser)->withSession(['auth.strong' => true])->postJson('/admin/check-in', ['value' => 't10000'])
            ->assertOk()->assertJson(['ok' => true, 'code' => 'T-10000']);
        $this->assertSame('checked_in', $next->fresh()->status);
    }

    public function test_a_consent_link_is_answered_once_even_by_two_requests_at_the_same_moment(): void
    {
        $teen = $this->teen($this->home, ['status' => 'pending_consent']);
        $guardian = $teen->guardian()->create(['name' => 'Example Parent', 'phone' => '+254700000001', 'email' => 'parent@example.org']);
        $plain = ConsentToken::issueFor($guardian);
        // Both requests found the link unused before either had answered.
        [$first, $second] = [ConsentToken::findUsable($plain), ConsentToken::findUsable($plain)];

        app(ConsentService::class)->record($first, false, null, false);
        try {
            app(ConsentService::class)->record($second, true, 'ok', false);
            $this->fail('The second answer was taken.');
        } catch (HttpException $e) {
            $this->assertSame(410, $e->getStatusCode());
        }

        $this->assertSame('declined', $guardian->fresh()->consent_status);
        $this->assertSame('withdrawn', $teen->fresh()->status);
    }

    public function test_the_pass_is_emailed_after_the_answer_is_saved(): void
    {
        $teen = $this->teen($this->home, ['status' => 'pending_consent']);
        $guardian = $teen->guardian()->create(['name' => 'Example Parent', 'phone' => '+254700000001', 'email' => 'parent@example.org']);
        $level = DB::transactionLevel();
        $seen = null;
        OutboundMessage::creating(function () use (&$seen) {
            $seen ??= DB::transactionLevel();
        });

        app(ConsentService::class)->record(ConsentToken::findUsable(ConsentToken::issueFor($guardian)), true, 'ok', false);

        $this->assertSame($level, $seen, 'The email went out while the records were still locked.');
    }

    private function googleReturns(string $email): void
    {
        config(['services.google.client_id' => 'x', 'services.google.client_secret' => 'y', 'genalpha.require_two_factor' => true, 'genalpha.two_factor_email' => true]);
        $user = (new GoogleUser)->setRaw(['email_verified' => true])->map(['email' => $email]);
        $provider = Mockery::mock(GoogleProvider::class);
        $provider->shouldReceive('user')->andReturn($user);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    /** A login somebody made with an address that is not theirs, still signed in on their device. */
    private function squatted(): User
    {
        $user = User::factory()->unverified()->create(['email' => 'owner@example.org', 'password' => 'the-other-persons-password', 'role' => null]);
        $user->giveRole('organiser', $this->otherEvent());
        $user->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now(), 'remember_token' => 'theirs'])->save();
        DB::table('sessions')->insert(['id' => 'their-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        return $user;
    }

    private function assertClaimed(User $user): void
    {
        $user->refresh();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertFalse(Hash::check('the-other-persons-password', $user->password));
        $this->assertFalse($user->hasTwoFactor());
        $this->assertNotSame('theirs', $user->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'their-device']);
    }

    public function test_google_gives_an_unconfirmed_login_to_the_owner_of_the_address(): void
    {
        $user = $this->squatted();
        $this->googleReturns('owner@example.org');

        $this->get('/auth/google/callback')->assertRedirect(route('two-factor.challenge')); // a code to their inbox, as for everyone

        $this->assertClaimed($user);
        // They have no password of their own yet: a link to set one.
        $this->assertSame(1, OutboundMessage::query()->withoutGlobalScopes()->where('purpose', 'staff_invite')->count());
    }

    public function test_google_leaves_a_confirmed_login_as_it_is(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.org', 'password' => 'my-own-long-password', 'role' => null]);
        $user->giveRole('judge', $this->home);
        $this->googleReturns('owner@example.org');

        $this->get('/auth/google/callback')->assertRedirect(route('two-factor.challenge'));

        $this->assertTrue(Hash::check('my-own-long-password', $user->fresh()->password));
    }

    public function test_the_set_password_link_clears_what_was_set_up_before(): void
    {
        $user = $this->squatted();
        $token = app('auth.password')->broker('staff_invites')->createToken($user);

        $this->post('/staff/welcome', ['token' => $token, 'email' => 'owner@example.org', 'password' => 'my-own-long-password', 'password_confirmation' => 'my-own-long-password'])
            ->assertRedirect(route('login'));

        $this->assertClaimed($user);
        $this->assertTrue(Hash::check('my-own-long-password', $user->fresh()->password));
    }

    public function test_inviting_an_unconfirmed_login_sends_a_link_to_set_its_password(): void
    {
        $user = $this->squatted();
        Auth::logout();
        $organiser = User::query()->withRole(['organiser'])->first();

        $this->actingAs($organiser)->withSession([Event::SESSION_KEY => $this->home->id, 'auth.strong' => true, 'auth.password_confirmed_at' => time()])
            ->post('/admin/staff', ['name' => 'Example Mentor', 'email' => 'owner@example.org', 'role' => 'mentor'])->assertSessionHasNoErrors();

        $body = OutboundMessage::query()->where('purpose', 'staff_invitation')->latest('id')->value('body');
        $this->assertStringContainsString('[set-password link, not kept]', $body);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'owner@example.org']);
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }
}
