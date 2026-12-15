<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Organisation;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** An organisation signs itself up (ROADMAP-V5 Part C, DECISIONS 131). */
class SignupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        config(['hatua.signup' => true]);
    }

    private function form(array $over = []): array
    {
        return array_merge([
            'organisation' => 'St Mary’s School, Nakuru', 'name' => 'Amina Example', 'email' => 'Amina@Example.org',
            'password' => 'a long enough password', 'password_confirmation' => 'a long enough password', 'terms' => true,
        ], $over);
    }

    public function test_it_is_off_on_the_genalpha_site(): void
    {
        config(['hatua.signup' => false]);
        $this->get('/start')->assertNotFound();
        $this->post('/start', $this->form())->assertNotFound();
        $this->assertDatabaseMissing('users', ['email' => 'amina@example.org']);
    }

    public function test_an_organisation_signs_up_on_starter_with_a_first_draft_event(): void
    {
        $this->get('/start')->assertOk()->assertInertia(fn ($p) => $p->component('Auth/Signup')->where('plan.id', 'starter'));
        $this->post('/start', $this->form())->assertRedirect(route('verification.notice'));

        $org = Organisation::where('name', 'St Mary’s School, Nakuru')->firstOrFail();
        $this->assertSame(['st-marys-school-nakuru', 'starter'], [$org->slug, $org->plan]);
        $event = $org->events()->sole();
        $this->assertTrue($event->isDraft());
        $this->assertSame('St Mary’s School, Nakuru hackathon', $event->name);
        $this->assertSame('school', $event->tracks()[0]['key'], 'From the School innovation day template');
        $this->assertSame(60, $event->setting('capacity.teens'));
        $this->assertSame('amina@example.org', $event->setting('contact_email'));

        $user = User::where('email', 'amina@example.org')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('organiser', $user->roleIn($event));
        $this->assertNull($user->roleIn(Event::where('organisation_id', '!=', $org->id)->firstOrFail()), 'Nobody at GenAlpha');
        $this->assertNull($user->email_verified_at);
        $this->assertSame($event->id, session(Event::SESSION_KEY));
        $this->assertSame(route('admin.events.basics'), session('url.intended'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'organisation.signed_up', 'subject' => 'st-marys-school-nakuru']);

        // Once the email is checked, their own event opens.
        $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->get($link)->assertRedirect();
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->get('/admin/event/basics')->assertOk()->assertInertia(fn ($p) => $p->where('basics.name', 'St Mary’s School, Nakuru hackathon'));
        // GenAlpha's event is public, but its dashboard is not theirs.
        $this->get('/e/'.config('event.slug'))->assertRedirect('/');
        $this->get('/admin/event/basics')->assertForbidden();
    }

    public function test_the_form_is_checked(): void
    {
        $this->post('/start', $this->form(['organisation' => '', 'terms' => false, 'password_confirmation' => 'other']))
            ->assertSessionHasErrors(['organisation', 'terms', 'password']);
        $this->post('/start', $this->form(['password' => 'short', 'password_confirmation' => 'short']))->assertSessionHasErrors('password');
        $existing = User::withRole('organiser')->firstOrFail();
        $this->post('/start', $this->form(['email' => strtoupper($existing->email)]))
            ->assertSessionHasErrors(['email' => 'There is a login with this email already. Sign in instead, or use another address.']);
        $this->post('/start', $this->form(['website' => 'spam']))->assertRedirect('/start');
        $this->assertSame(1, Organisation::count());
        $this->assertGuest();
    }

    public function test_slugs_never_clash_or_take_the_sites_own(): void
    {
        $this->post('/start', $this->form(['organisation' => 'Admin', 'email' => 'a@example.org']));
        auth()->logout();
        $this->post('/start', $this->form(['organisation' => 'Admin', 'email' => 'b@example.org']));
        $this->assertSame(['admin-2', 'admin-3'], Organisation::where('name', 'Admin')->orderBy('id')->pluck('slug')->all());
        $this->assertSame(['admin-hackathon', 'admin-hackathon-2'], Event::whereIn('organisation_id', Organisation::where('name', 'Admin')->pluck('id'))->orderBy('id')->pluck('slug')->all());
    }

    public function test_the_product_page_starts_free_at_sign_up(): void
    {
        config(['hatua.install' => 'hatua']);
        $this->get('/hatua')->assertInertia(fn ($p) => $p->component('Hatua/Home')->where('signup', '/start'));
    }
}
