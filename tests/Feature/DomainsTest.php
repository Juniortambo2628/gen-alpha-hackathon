<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Organisation;
use App\Models\Registration;
use App\Models\User;
use App\Support\DomainCheck;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** White label, stage 4 (ROADMAP-V5 B2, DECISIONS 124): each organisation's own web address. */
class DomainsTest extends TestCase
{
    use RefreshDatabase;

    private Event $home;

    private Event $other;

    private Organisation $school;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hatua.base_domain' => 'hatua.test', 'app.url' => 'https://hatua.test']);
        $this->seed(DemoSeeder::class);
        $this->home = Event::current();
        $this->school = Organisation::create(['name' => 'Sample Academy', 'slug' => 'sample-academy', 'plan' => 'network']); // its own domain needs Network (DECISIONS 131)
        $settings = array_merge($this->home->settings, ['slug' => 'innovation-day', 'name' => 'Innovation Day']);
        $this->other = Event::create(['organisation_id' => $this->school->id, 'slug' => 'innovation-day', 'name' => 'Innovation Day', 'settings' => $settings]);
        Event::forgetCurrent();
    }

    private function slugOn(string $url): ?string
    {
        $slug = null;
        $this->get($url)->assertOk()->assertInertia(function ($p) use (&$slug) {
            $slug = $p->toArray()['props']['eventSlug'];
        });

        return $slug;
    }

    /** An organiser of the school, signed in. */
    private function schoolOrganiser(): User
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'role' => null]);
        $user->giveRole('organiser', $this->other);

        return $user;
    }

    private function dnsSays(array $txt): void
    {
        $this->app->instance(DomainCheck::class, new class($txt) extends DomainCheck
        {
            public function __construct(private array $values) {}

            public function txt(string $name): array
            {
                return $this->values[$name] ?? [];
            }
        });
    }

    public function test_the_install_address_works_as_before(): void
    {
        $this->assertSame($this->home->slug, $this->slugOn('https://hatua.test/school'));
        // Any other name that reaches the server sends the visitor to the install's address (DECISIONS 133).
        $this->get('http://localhost/school')->assertRedirect('https://hatua.test/school');
    }

    public function test_an_organisations_subdomain_opens_its_newest_event(): void
    {
        $this->assertSame('innovation-day', $this->slugOn('https://sample-academy.hatua.test/school'));
        $this->get('https://sample-academy.hatua.test/')->assertOk()->assertInertia(fn ($p) => $p->where('org.name', 'Sample Academy'));
        // A name that is no organisation's, or a deeper one, is not one of the school's addresses.
        $this->get('https://a.b.hatua.test/school')->assertRedirect('https://hatua.test/school');
        $this->get('https://nobody.hatua.test/school')->assertRedirect('https://hatua.test/school');
    }

    public function test_an_organisations_address_never_opens_another_organisations_event(): void
    {
        // Chosen on the install's address, then the school's subdomain: the school's event, not the one chosen.
        $this->get('https://hatua.test/e/'.$this->home->slug.'/school')->assertRedirect();
        $this->assertSame('innovation-day', $this->slugOn('https://sample-academy.hatua.test/school'));
        // Its links and passes for other organisations' events are not found there.
        $this->get('https://sample-academy.hatua.test/e/'.$this->home->slug)->assertNotFound();
        Event::forgetCurrent(); // outside a request: the install's own event again
        $r = Registration::where('event_id', $this->home->id)->whereNotNull('qr_token')->firstOrFail();
        $this->get('https://sample-academy.hatua.test/pass/'.$r->qr_token)->assertNotFound();
        $this->get('https://hatua.test/pass/'.$r->qr_token)->assertOk();
    }

    public function test_an_organiser_adds_a_domain_and_it_is_used_only_once_dns_proves_it(): void
    {
        $user = $this->schoolOrganiser();
        $at = 'https://sample-academy.hatua.test';
        $this->actingAs($user)->get("$at/admin/branding?section=domain")->assertOk()
            ->assertInertia(fn ($p) => $p->where('addresses.subdomain', 'sample-academy.hatua.test')->where('addresses.domain', null));

        $this->actingAs($user)->post("$at/admin/branding/domain", ['domain' => 'https://Hackathon.Sample.ac.ke/'])->assertSessionHasNoErrors();
        $org = $this->school->fresh();
        $this->assertSame('hackathon.sample.ac.ke', $org->domain);
        $this->assertNull($org->domain_verified_at);
        $this->assertStringStartsWith('hatua-', $org->domain_token);
        // Not checked yet: the domain is nobody's, so it leads to the install's own address and gets no certificate.
        $this->get('https://hackathon.sample.ac.ke/school')->assertRedirect('https://hatua.test/school');
        $this->get('/_domains/tls-check?domain=hackathon.sample.ac.ke')->assertNotFound();

        $this->dnsSays(['_hatua.hackathon.sample.ac.ke' => ['someone-else']]);
        $this->actingAs($user)->post("$at/admin/branding/domain/verify")->assertSessionHasErrors('verify');
        $this->assertNull($org->fresh()->domain_verified_at);

        $this->dnsSays(['_hatua.hackathon.sample.ac.ke' => [$org->domain_token]]);
        $this->actingAs($user)->post("$at/admin/branding/domain/verify")->assertSessionHasNoErrors();
        $this->assertNotNull($org->fresh()->domain_verified_at);
        $this->assertSame('innovation-day', $this->slugOn('https://hackathon.sample.ac.ke/school'));
        $this->get('/_domains/tls-check?domain=hackathon.sample.ac.ke')->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'domain.verified']);

        // A new domain starts unchecked again; removing it stops using it.
        $this->actingAs($user)->post("$at/admin/branding/domain", ['domain' => 'events.sample.ac.ke']);
        $this->assertNull($this->school->fresh()->domain_verified_at);
        $this->actingAs($user)->delete("$at/admin/branding/domain")->assertSessionHasNoErrors();
        $this->assertNull($this->school->fresh()->domain);
    }

    public function test_a_domain_cannot_be_the_hatua_sites_own_or_another_organisations(): void
    {
        $this->school->forceFill(['domain' => 'taken.example.org', 'domain_verified_at' => now()])->save();
        $user = User::withRole('organiser')->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();
        foreach (['hatua.test', 'other.hatua.test', 'taken.example.org', 'not a domain', 'localhost'] as $domain) {
            $this->actingAs($user)->post('/admin/branding/domain', ['domain' => $domain])->assertSessionHasErrors('domain');
        }
        $this->assertNull($this->home->organisation->fresh()->domain);
    }

    public function test_the_tls_check_answers_only_for_our_addresses(): void
    {
        $this->get('/_domains/tls-check?domain=hatua.test')->assertOk();
        $this->get('/_domains/tls-check?domain=sample-academy.hatua.test')->assertOk();
        $this->get('/_domains/tls-check?domain=nobody.hatua.test')->assertNotFound();
        $this->get('/_domains/tls-check?domain=example.com')->assertNotFound();
        $this->get('/_domains/tls-check')->assertNotFound();
    }

    public function test_judges_cannot_change_the_address(): void
    {
        $judge = User::withRole('judge')->firstOrFail();
        $judge->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($judge)->post('/admin/branding/domain', ['domain' => 'x.example.org'])->assertForbidden();
    }

    public function test_without_a_base_domain_there_are_no_subdomains(): void
    {
        config(['hatua.base_domain' => null]);
        $this->get('https://sample-academy.hatua.test/school')->assertRedirect('https://hatua.test/school');
        $this->assertSame([], $this->school->addresses());
    }
}
