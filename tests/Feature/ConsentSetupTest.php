<?php

namespace Tests\Feature;

use App\Models\ConsentGrant;
use App\Models\Event;
use App\Models\Guardian;
use App\Models\Registration;
use App\Models\User;
use App\Services\ConsentService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The event builder's consent step (ROADMAP-V5 B3 stage 5, DECISIONS 130): who may consent, and the organisers' words. */
class ConsentSetupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function organiser(): User
    {
        $user = User::withRole('organiser')->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    private function save(array $over = [])
    {
        return $this->actingAs($this->organiser())->post('/admin/event/consent', array_replace_recursive([
            'school' => true, 'self' => true, 'age_of_majority' => 18,
            'wording' => ['guardian' => '', 'school' => '', 'self' => ''],
        ], $over));
    }

    private function school(): array
    {
        return [
            'school' => 'Sample High School', 'rep_name' => 'Juma Example', 'rep_role' => 'teacher',
            'rep_phone' => '0712 000 333', 'rep_email' => 'juma.example@example.org', 'media_consent' => 'opt_out',
            'students' => "Zawadi Example, 14\n", 'authorised_ack' => true, 'parents_ack' => true, 'safeguarding_ack' => true,
            'privacy_ack' => true, 'signed_name' => 'Juma Example', 'signed_on' => now('Africa/Nairobi')->toDateString(),
        ];
    }

    private function adult(): array
    {
        return [
            'full_name' => 'Wanjiru Example', 'age' => 19, 'email' => 'wanjiru.example@example.org', 'phone' => '0712 000 444',
            'media_consent' => 'opt_in', 'participation_ack' => true, 'conduct_ack' => true, 'privacy_ack' => true,
        ];
    }

    public function test_the_page_shows_the_events_consent_and_saving_it_untouched_stores_nothing(): void
    {
        $this->actingAs($this->organiser())->get('/admin/event/consent')->assertOk()->assertInertia(fn ($p) => $p
            ->component('Admin/Consent')
            ->where('school', true)->where('self', true)->where('ageOfMajority', 18)
            ->where('wording', ['guardian' => '', 'school' => '', 'self' => '']));

        $this->save()->assertSessionHasNoErrors()->assertSessionHas('success', 'Nothing to save: consent is as it was.');
        $this->assertNull(Event::current()->fresh()->overrides);
    }

    public function test_paths_age_and_words_are_saved_as_the_differences_only(): void
    {
        Event::current()->applyOverrides(['shortlist' => 4]);
        $this->save(['school' => false, 'age_of_majority' => 21, 'wording' => ['self' => "  Call Amina on 0700 000 000.\r\n\r\n\r\n\r\nPhotos go on our site.  "]])
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Consent saved.');

        $event = Event::current()->fresh();
        $this->assertEquals([
            'shortlist' => 4,
            'consent' => ['school' => false, 'age_of_majority' => 21, 'wording' => ['self' => "Call Amina on 0700 000 000.\n\nPhotos go on our site."]],
        ], $event->overrides);
        $this->assertDatabaseHas('audit_logs', ['action' => 'event.consent']);
        Event::forgetCurrent();
        $this->get('/school')->assertNotFound();
        $this->get('/participant')->assertOk()->assertInertia(fn ($p) => $p->where('ageOfMajority', 21)->where('ownWords', "Call Amina on 0700 000 000.\n\nPhotos go on our site."));

        // Back to how they were: the consent override goes, the rest stays.
        $this->save()->assertSessionHasNoErrors();
        $this->assertEquals(['shortlist' => 4], Event::current()->fresh()->overrides);
    }

    public function test_an_event_whose_base_differs_stores_what_differs_from_that_base(): void
    {
        $event = Event::current();
        $base = $event->baseSettings();
        $base['consent'] = ['school' => false, 'self' => true, 'age_of_majority' => 18, 'wording' => ['guardian' => 'Our words.']];
        $event->forceFill(['base' => $base, 'overrides' => null])->save();
        $event->applyOverrides([]);
        Event::forgetCurrent();

        $this->actingAs($this->organiser())->get('/admin/event/consent')
            ->assertInertia(fn ($p) => $p->where('school', false)->where('wording.guardian', 'Our words.'));
        $this->save(['school' => false, 'wording' => ['guardian' => 'Our words.']])->assertSessionHasNoErrors();
        $this->assertNull(Event::current()->fresh()->overrides);
        $this->save(['school' => true])->assertSessionHasNoErrors();
        $this->assertEquals(['consent' => ['school' => true, 'wording' => ['guardian' => '']]], Event::current()->fresh()->overrides);
    }

    public function test_the_words_in_force_are_kept_with_each_consent(): void
    {
        $this->save(['wording' => ['school' => 'School words.', 'self' => 'Adult words.', 'guardian' => 'Parent words.']])->assertSessionHasNoErrors();
        Event::forgetCurrent();
        auth()->logout();

        $this->get('/school')->assertInertia(fn ($p) => $p->where('ownWords', 'School words.'));
        $this->post('/school', $this->school())->assertSessionHasNoErrors();
        $this->post('/participant', $this->adult())->assertSessionHasNoErrors();
        $grant = ConsentGrant::latest('id')->firstOrFail();
        $this->assertSame('School words.', $grant->consent_wording);
        $this->assertSame('Adult words.', Registration::where('consent_basis', 'self')->latest('id')->firstOrFail()->consent_wording);

        // A parent's link: the page shows the words, and the answer keeps them, even once they change.
        $guardian = Guardian::query()->whereHas('registration', fn ($q) => $q->where('status', 'pending_consent'))->firstOrFail();
        $url = app(ConsentService::class)->sendLink($guardian->registration);
        $token = substr($url, strrpos($url, '/') + 1);
        $this->get("/consent/$token")->assertOk()->assertInertia(fn ($p) => $p->where('ownWords', 'Parent words.'));
        $this->actingAs($this->organiser());
        $this->save(['wording' => ['guardian' => 'Newer words.']])->assertSessionHasNoErrors();
        Event::forgetCurrent();
        auth()->logout();
        $this->post("/consent/$token", ['consent' => 'yes', 'photo_preference' => 'group_only'])->assertSessionHasNoErrors();
        $this->assertSame('Newer words.', $guardian->fresh()->consent_wording, 'The words on the page when they answered');
        $this->save(['wording' => ['guardian' => 'Different again.']]);
        $this->assertSame('Newer words.', $guardian->fresh()->consent_wording);
    }

    public function test_the_form_is_checked(): void
    {
        $this->save(['age_of_majority' => 12])->assertSessionHasErrors('age_of_majority');
        $this->save(['wording' => ['self' => str_repeat('a', 1201)]])->assertSessionHasErrors('wording.self');
        $this->save(['wording' => ['other' => 'x']])->assertSessionHasErrors('wording');
        $this->assertNull(Event::current()->fresh()->overrides);

    }

    public function test_judges_and_mentors_cannot_open_it(): void
    {
        foreach (['judge', 'mentor'] as $role) {
            $user = User::withRole($role)->firstOrFail();
            $user->forceFill(['email_verified_at' => now()])->save();
            $this->actingAs($user)->get('/admin/event/consent')->assertForbidden();
            $this->actingAs($user)->post('/admin/event/consent', ['school' => false])->assertForbidden();
        }
    }
}
