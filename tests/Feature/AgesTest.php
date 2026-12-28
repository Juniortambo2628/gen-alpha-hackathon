<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Household;
use App\Models\Organisation;
use App\Models\Registration;
use App\Models\SiteContent;
use App\Models\User;
use App\Services\ConsentPaths;
use App\Services\EventBuilder;
use App\Services\EventTemplates;
use App\Services\TeamDraw;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Each event says who it is for (DECISIONS 144): its ages decide the forms, the school lists and the team draw. */
class AgesTest extends TestCase
{
    use RefreshDatabase;

    private const BASICS = [
        'name' => 'Innovation Day', 'slug' => 'innovation-day', 'date' => '2027-03-20', 'start_time' => '09:00', 'end_time' => '15:00',
        'online' => false, 'venue' => 'Main hall, Sample Academy', 'part_of' => '', 'audience' => 'school', 'participants' => 60, 'teams' => 8,
        'contact_email' => 'events@sample.ac.ke', 'contact_phone' => '',
    ];

    private Event $festival;

    private Event $school;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->festival = Event::current();
        $org = Organisation::create(['name' => 'Sample Academy', 'slug' => 'sample-academy', 'plan' => 'network']);
        $this->school = EventBuilder::create($org, self::BASICS, EventTemplates::settings('school_day'));
        $this->school->forceFill(['status' => Event::PUBLISHED])->save();
    }

    private function child(int $age, ?string $track = null): Registration
    {
        $r = new Registration(['event_id' => Event::current()->id, 'role' => 'teen', 'status' => 'checked_in', 'first_name' => 'Example',
            'age' => $age, 'age_track' => $track ?? Household::trackFor($age), 'joining_mode' => 'in_person']);
        $r->issuePass();
        $r->save();

        return $r;
    }

    public function test_the_festival_keeps_its_ages_and_an_older_event_with_no_setting_behaves_as_before(): void
    {
        $this->assertSame([13, 17], $this->festival->ages());
        $this->assertSame([5, 17], $this->festival->childAges());

        $settings = $this->festival->settings;
        unset($settings['ages']);
        $this->festival->settings = $settings;
        $this->assertSame([13, 17], $this->festival->ages());
        $this->assertSame([5, 17], $this->festival->childAges());
    }

    public function test_the_festivals_pages_name_its_events_ages_in_every_language(): void
    {
        foreach (['en' => 'Ages 13 to 17 · ', 'sw' => 'Miaka 13 hadi 17 · ', 'fr' => '13 à 17 ans · '] as $locale => $words) {
            app()->setLocale($locale);
            $this->assertStringStartsWith($words, SiteContent::get('register')['eyebrow']);
        }
        app()->setLocale('en');
        $this->festival->applyOverrides(['ages' => ['min' => 9, 'max' => 12]]);
        Event::forgetCurrent();
        $this->assertStringStartsWith('Ages 9 to 12 · ', SiteContent::get('register')['eyebrow']);
    }

    public function test_a_school_day_draws_its_eleven_year_olds_into_teams(): void
    {
        $this->assertSame([11, 17], $this->school->ages());
        Event::choose($this->school);
        $young = $this->child(11);
        $old = $this->child(17);
        $below = $this->child(10);
        $noAge = $this->child(12);
        $noAge->forceFill(['age' => null])->save();

        app(TeamDraw::class)->run($this->school, false);

        $this->assertNotNull($young->fresh()->team_id);
        $this->assertNotNull($old->fresh()->team_id);
        $this->assertNotNull($noAge->fresh()->team_id);
        $this->assertNull($below->fresh()->team_id);
    }

    public function test_the_festival_still_leaves_its_younger_children_out_of_the_draw(): void
    {
        Event::choose($this->festival);
        $this->assertFalse($this->child(12)->inHackathon());
        $this->assertTrue($this->child(13)->inHackathon());
        $this->assertTrue($this->child(30, Registration::ADULT_TRACK)->inHackathon());
    }

    public function test_school_lists_follow_the_events_ages(): void
    {
        Event::choose($this->school);
        $this->assertCount(2, ConsentPaths::parseStudents("Zawadi Example, 11\nBaraka Example, 17"));
        try {
            ConsentPaths::parseStudents("Zawadi Example, 11\nBaraka Example, 10\nAmani Example, 18");
            $this->fail('A ten-year-old is too young for this event.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Check line 2, 3', $e->errors()['students'][0]);
            $this->assertStringContainsString('ages are 11 to 17', $e->errors()['students'][0]);
        }
    }

    public function test_family_forms_follow_the_events_ages(): void
    {
        $child = fn ($age) => ['children' => [['name' => 'Zawadi Example', 'age' => $age, 'track' => Household::trackFor($age)]]];
        $e = $this->school->slug;
        $this->get("/e/$e");
        $this->post('/family', $child(8))->assertSessionHasErrors(['children.0.age' => 'Children must be 11 to 17.', 'children.0.track']);
        $this->post('/family', $child(11))->assertSessionDoesntHaveErrors(['children.0.age', 'children.0.track']);
        $this->assertSame(['9-12', '13-17'], array_keys(Household::tracksFor($this->school)));
    }

    public function test_the_sign_up_form_follows_the_ages_and_takes_a_number_from_another_country(): void
    {
        config(['genalpha.public_signup' => true]);
        $this->get('/e/'.$this->school->slug);
        $form = ['role' => 'teen', 'first_name' => 'Zawadi', 'age' => 11, 'county' => 'Nairobi', 'joining_mode' => 'in_person', 'kca_rep' => '0',
            'guardian_name' => 'Parent Example', 'guardian_email' => 'parent@example.com', 'guardian_phone' => '+256 712 345 678'];
        $this->post('/register', ['age' => 10] + $form)->assertSessionHasErrors(['age' => 'This is for participants aged 11 to 17.']);
        $this->post('/register', ['guardian_phone' => '256 712'] + $form)->assertSessionHasErrors('guardian_phone');
        $this->post('/register', $form)->assertSessionHasNoErrors();
        $made = Registration::anyEvent()->where('event_id', $this->school->id)->latest('id')->first();
        $this->assertSame(11, $made->age);
        $this->assertSame('+256712345678', $made->guardian->phone);
    }

    public function test_organisers_set_the_ages_on_event_basics(): void
    {
        $lead = User::factory()->create(['email_verified_at' => now(), 'role' => null]);
        $lead->giveRole('organiser', $this->school);
        $this->actingAs($lead)->get('/e/'.$this->school->slug);
        $post = fn (array $ages) => $this->actingAs($lead)->post('/admin/event/basics', $ages + self::BASICS);

        $post(['age_min' => 15, 'age_max' => 12])->assertSessionHasErrors('age_max');
        $post(['age_min' => 9, 'age_max' => 12])->assertSessionHasNoErrors();
        $this->assertSame([9, 12], $this->school->fresh()->ages());
        $this->assertSame([9, 12], $this->school->fresh()->childAges());

        // The oldest is "up to adulthood" when it is the last year before it, so it follows a later change of that age.
        $post(['age_min' => 14, 'age_max' => 17])->assertSessionHasNoErrors();
        $this->assertNull($this->school->fresh()->setting('ages.max'));
        $this->assertSame([14, 17], $this->school->fresh()->ages());

        // Saving something else, with no ages in the form, leaves them alone.
        $post([])->assertSessionHasNoErrors();
        $this->assertSame([14, 17], $this->school->fresh()->ages());
    }
}
