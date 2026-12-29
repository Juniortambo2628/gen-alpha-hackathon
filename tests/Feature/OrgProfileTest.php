<?php

namespace Tests\Feature;

use App\Messaging\Messenger;
use App\Models\Event;
use App\Models\Organisation;
use App\Models\SiteContent;
use App\Models\User;
use App\Support\Brand;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/** White label, stage 2 (ROADMAP-V5 B2, DECISIONS 122): each organisation's emails, footer, partners and privacy contact. */
class OrgProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->artisan('genalpha:sync-content');
        Storage::fake('local');
        Brand::forget();
    }

    private function as(string $role)
    {
        $user = User::withRole($role)->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();

        return $this->actingAs($user);
    }

    private function org(): Organisation
    {
        return Event::current()->organisation->fresh();
    }

    /** The newest email actually handed to the mailer. */
    private function lastMail(): Email
    {
        return collect(app('mailer')->getSymfonyTransport()->messages())->last()->getOriginalMessage();
    }

    public function test_the_installs_own_organisation_keeps_its_footer_partners_and_wording(): void
    {
        $this->get('/')->assertInertia(fn ($p) => $p->where('org.name', 'Lawyers Hub')->where('org.own', true)
            ->where('org.privacyEmail', 'info@lawyershubafrica.com')
            ->has('org.partners', 4)->where('org.partners.0.src', '/brand/altf-2026.png')->where('org.partners.0.header', true)
            ->where('org.partners.2.header', false));
        $privacy = SiteContent::get('privacy');
        $this->assertStringContainsString('run by Lawyers Hub with the State Department', $privacy['sections'][0]['text'][0]);
        $this->assertStringNotContainsString('{organisation}', json_encode(SiteContent::get('parents')));

        app(Messenger::class)->send('parent@gmail.com', null, 'Hello', 'Body');
        $mail = $this->lastMail();
        $this->assertSame(config('mail.from.name'), $mail->getFrom()[0]->getName());
        $this->assertSame('info@lawyershubafrica.com', $mail->getReplyTo()[0]->getAddress());
    }

    public function test_another_organisations_event_names_that_organisation_and_none_of_our_partners(): void
    {
        $school = Organisation::create(['name' => 'Sample Academy', 'slug' => 'sample-academy']);
        $other = Event::create(['organisation_id' => $school->id, 'slug' => 'innovation-day', 'name' => 'Innovation Day',
            'settings' => array_merge(Event::current()->settings, ['name' => 'Innovation Day', 'contact_email' => 'office@sample.ac.ke'])]);

        $this->withSession([Event::SESSION_KEY => $other->id])->get('/privacy')->assertInertia(fn ($p) => $p
            ->where('org.name', 'Sample Academy')->where('org.own', false)->where('org.partners', [])
            ->where('org.privacyEmail', 'office@sample.ac.ke')
            ->where('content.sections.0.text.1', fn ($t) => str_starts_with($t, 'Sample Academy decides what information is collected')));
    }

    public function test_an_organiser_sets_the_sender_reply_to_footer_and_privacy_email(): void
    {
        $this->as('organiser')->post('/admin/branding/profile', [
            'email_name' => 'Sample Academy Hackathon', 'reply_to' => 'Events@Sample.ac.ke', 'privacy_email' => 'dpo@sample.ac.ke',
            'footer_about' => 'Our school innovation day.', 'footer_place' => 'Kisumu', 'partners_custom' => false,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(['email_name' => 'Sample Academy Hackathon', 'reply_to' => 'events@sample.ac.ke', 'privacy_email' => 'dpo@sample.ac.ke',
            'footer_about' => 'Our school innovation day.', 'footer_place' => 'Kisumu'], $this->org()->profile);

        app(Messenger::class)->send('parent@gmail.com', null, 'Hello', 'Body');
        $mail = $this->lastMail();
        $this->assertSame('Sample Academy Hackathon', $mail->getFrom()[0]->getName());
        $this->assertSame(config('mail.from.address'), $mail->getFrom()[0]->getAddress(), 'The address stays the install\'s');
        $this->assertSame('events@sample.ac.ke', $mail->getReplyTo()[0]->getAddress());

        $this->get('/')->assertInertia(fn ($p) => $p->where('org.footerAbout', 'Our school innovation day.')->where('org.footerPlace', 'Kisumu')
            ->where('org.privacyEmail', 'dpo@sample.ac.ke'));

        // Emptied, each falls back again.
        $this->as('organiser')->post('/admin/branding/profile', ['email_name' => '', 'reply_to' => '', 'partners_custom' => false])->assertSessionHasNoErrors();
        $this->assertNull($this->org()->profile);
    }

    public function test_a_sender_name_cannot_carry_a_header(): void
    {
        $this->as('organiser')->post('/admin/branding/profile', ['email_name' => "Name\r\nBcc: x@evil.test", 'partners_custom' => false])
            ->assertSessionHasErrors('email_name');
        $this->as('organiser')->post('/admin/branding/profile', ['reply_to' => 'not an email', 'partners_custom' => false])->assertSessionHasErrors('reply_to');
        $this->assertNull($this->org()->profile);
    }

    public function test_partners_are_uploaded_ordered_shown_and_taken_back(): void
    {
        $this->as('organiser')->post('/admin/branding/profile', ['partners_custom' => true, 'partners' => [
            ['name' => 'County Government', 'logo' => UploadedFile::fake()->image('county.png', 300, 100), 'header' => true],
            ['name' => 'Lawyers Hub', 'src' => '/brand/lawyershub-logo.png', 'header' => false], // one of ours, kept
        ]])->assertSessionHasNoErrors();

        $list = $this->org()->profile['partners'];
        $this->assertSame('County Government', $list[0]['name']);
        $this->assertMatchesRegularExpression('/^partner-[a-f0-9]{16}\.png$/', $list[0]['file']);
        $this->assertSame(['name' => 'Lawyers Hub', 'header' => false, 'src' => '/brand/lawyershub-logo.png'], $list[1]);
        $src = "/brand-files/lawyers-hub/{$list[0]['file']}";
        $this->get('/')->assertInertia(fn ($p) => $p->has('org.partners', 2)->where('org.partners.0.src', $src)->where('org.partners.0.header', true));
        $this->get($src)->assertOk();

        // Saved again with the uploaded one kept by its address: the same file, not a copy.
        $this->as('organiser')->post('/admin/branding/profile', ['partners_custom' => true, 'partners' => [
            ['name' => 'County', 'src' => $src, 'header' => false],
        ]])->assertSessionHasNoErrors();
        $this->assertSame($list[0]['file'], $this->org()->profile['partners'][0]['file']);

        // An empty list shows no partners; going back to the default deletes the file.
        $this->as('organiser')->post('/admin/branding/profile', ['partners_custom' => true])->assertSessionHasNoErrors();
        $this->get('/')->assertInertia(fn ($p) => $p->where('org.partners', []));
        $this->as('organiser')->post('/admin/branding/profile', ['partners_custom' => false])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing("brand/{$this->org()->id}/{$list[0]['file']}");
        $this->get('/')->assertInertia(fn ($p) => $p->has('org.partners', 4));
    }

    public function test_a_partner_needs_a_name_and_a_logo_of_its_own(): void
    {
        $this->as('organiser')->post('/admin/branding/profile', ['partners_custom' => true, 'partners' => [['name' => 'No Logo']]])
            ->assertSessionHasErrors(['partners.0.logo' => 'Add a logo for No Logo.']);
        $this->as('organiser')->post('/admin/branding/profile', ['partners_custom' => true, 'partners' => [['name' => 'Elsewhere', 'src' => 'https://evil.test/x.png']]])
            ->assertSessionHasErrors('partners.0.logo');
        $this->as('organiser')->post('/admin/branding/profile', ['partners_custom' => true, 'partners' => [['name' => '', 'logo' => UploadedFile::fake()->image('a.png', 100, 40)]]])
            ->assertSessionHasErrors('partners.0.name');
        $nine = array_fill(0, 9, ['name' => 'P', 'src' => '/brand/moringa-logo.png']);
        $this->as('organiser')->post('/admin/branding/profile', ['partners_custom' => true, 'partners' => $nine])->assertSessionHasErrors('partners');
        $this->assertNull($this->org()->profile);
    }

    public function test_judges_and_mentors_cannot_change_it(): void
    {
        foreach (['judge', 'mentor'] as $role) {
            $this->as($role)->post('/admin/branding/profile', ['email_name' => 'Taken', 'partners_custom' => false])->assertForbidden();
        }
        $this->assertNull($this->org()->profile);
    }
}
