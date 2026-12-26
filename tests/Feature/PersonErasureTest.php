<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ConsentToken;
use App\Models\Event;
use App\Models\ExpectedChild;
use App\Models\FeedbackResponse;
use App\Models\Guardian;
use App\Models\Household;
use App\Models\IdeaCard;
use App\Models\Organisation;
use App\Models\OutboundMessage;
use App\Models\Registration;
use App\Models\User;
use App\Services\Feedback;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** One person's details go when they ask, and 14 days after they withdraw (DECISIONS 137). */
class PersonErasureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function user(string $role): User
    {
        return User::withRole($role)->firstOrFail();
    }

    private function teen(string $status = 'confirmed'): Registration
    {
        $teen = Registration::where('role', 'teen')->whereHas('guardian')->whereNotNull('team_id')->firstOrFail();
        $teen->update(['status' => $status]);

        return $teen;
    }

    private function erase(Registration $r)
    {
        return $this->confirmed()->actingAs($this->user('safeguarding_lead'))->post("/admin/registrations/{$r->id}/erase");
    }

    public function test_everything_held_about_a_teen_and_their_parent_goes_and_the_teams_work_stays(): void
    {
        $teen = $this->teen();
        $teen->update(['first_name' => 'Zuhura', 'access_needs' => 'Ramp']);
        $team = $teen->team;
        $team->forceFill(['rep_registration_id' => $teen->id])->save();
        $guardian = $teen->guardian;
        ConsentToken::issueFor($guardian);
        OutboundMessage::create(['driver' => 'email', 'to' => 'parent@example.org', 'body' => 'x', 'status' => 'sent', 'registration_id' => $teen->id]);
        $card = IdeaCard::where('team_id', $team->id)->firstOrFail();
        $card->update(['registration_id' => $teen->id]);
        $vote = $card->votes()->create(['voter' => 'r:'.$teen->id, 'team_id' => $team->id]);
        $feedback = FeedbackResponse::create(['event_id' => $teen->event_id, 'voter_hash' => Feedback::key($teen), 'answers' => []]);
        ExpectedChild::create(['code' => 'E-9001', 'child_name' => 'Zuhura Example', 'registration_id' => $teen->id]);
        $others = Guardian::where('id', '!=', $guardian->id)->count();

        $this->erase($teen)->assertRedirect()->assertSessionHas('success');

        $teen->refresh();
        foreach (['first_name', 'child_name', 'access_needs', 'full_name', 'email', 'phone', 'qr_token', 'team_id'] as $column) {
            $this->assertNull($teen->$column, $column);
        }
        $this->assertSame('withdrawn', $teen->status);
        $this->assertNotNull($teen->age);
        $this->assertNull($teen->consentStatus());
        $this->assertNull(Guardian::find($guardian->id));
        $this->assertSame(0, ConsentToken::anyEvent()->where('guardian_id', $guardian->id)->count());
        $this->assertSame(0, OutboundMessage::anyEvent()->where('registration_id', $teen->id)->count());
        $this->assertSame(0, ExpectedChild::where('code', 'E-9001')->count());
        $this->assertNull($team->fresh()->rep_registration_id);
        $this->assertNull($card->fresh()->registration_id);
        $this->assertSame('x:'.$vote->id, $vote->fresh()->voter);
        $this->assertNull($feedback->fresh()->voter_hash);
        $this->assertSame($others, Guardian::count(), 'another family lost something');

        $entry = AuditLog::where('action', 'registration.erase')->sole();
        $this->assertSame($teen->code, $entry->subject);
        $this->assertStringNotContainsString('Zuhura', json_encode($entry));
    }

    public function test_somebody_who_came_still_counts_as_having_come(): void
    {
        $teen = $this->teen('checked_in');
        $this->erase($teen);

        $this->assertSame('checked_in', $teen->fresh()->status);
        $this->assertNotNull($teen->fresh()->team_id);
        $this->assertNull($teen->fresh()->first_name);
    }

    public function test_the_family_form_goes_with_the_last_child(): void
    {
        $home = Household::create(['code' => 'F-9001', 'source' => 'desk', 'parent_first_name' => 'Example', 'parent_last_name' => 'Parent', 'parent_phone' => '+254700000001', 'relationship' => 'mother', 'residence' => 'Nairobi', 'emergency_name' => 'E', 'emergency_phone' => '+254700000002', 'media_consent' => 'opt_in', 'parent_accompanies' => true, 'participation_ack' => true, 'safeguarding_ack' => true, 'privacy_ack' => true, 'signed_name' => 'E', 'signed_on' => '2026-12-01']);
        [$one, $two] = Registration::where('role', 'teen')->limit(2)->get()->each->update(['household_id' => $home->id])->all();

        $this->erase($one);
        $this->assertNotNull($home->fresh(), 'the other child still needs it');
        $this->erase($two);
        $this->assertNull($home->fresh());
    }

    public function test_only_the_safeguarding_lead_deletes_and_only_after_their_password(): void
    {
        $teen = $this->teen();
        $name = $teen->first_name;
        $this->post("/admin/registrations/{$teen->id}/erase")->assertRedirect('/login');
        foreach (['organiser', 'judge', 'mentor'] as $role) {
            $this->confirmed()->actingAs($this->user($role))->post("/admin/registrations/{$teen->id}/erase")->assertForbidden();
        }
        $this->flushSession();
        $this->actingAs($this->user('safeguarding_lead'))->post("/admin/registrations/{$teen->id}/erase")->assertRedirect('/confirm-password');
        $this->assertSame($name, $teen->fresh()->first_name);

        $this->actingAs($this->user('organiser'))->get('/admin/registrations')->assertInertia(fn ($p) => $p->where('erasable', []));
    }

    public function test_another_events_person_cannot_be_deleted(): void
    {
        $other = $this->otherEvent();
        $theirs = Registration::anyEvent()->where('event_id', $other->id)->sole();

        $this->erase($theirs)->assertNotFound();
        $this->assertSame('Theirs', Registration::anyEvent()->find($theirs->id)->first_name);
    }

    public function test_withdrawn_and_declined_details_go_after_fourteen_days_in_every_event(): void
    {
        $this->travelTo('2026-12-01 10:00');
        $gone = $this->teen('withdrawn');
        $stays = Registration::where('role', 'teen')->whereKeyNot($gone->id)->whereHas('guardian')->where('status', 'confirmed')->firstOrFail();
        $other = $this->otherEvent();

        $this->travelTo('2026-12-15 09:00');
        $this->artisan('genalpha:erase-withdrawn')->assertSuccessful();
        $this->assertNotNull($gone->fresh()->first_name, 'before 14 days');

        $this->travelTo('2026-12-15 11:00');
        $this->artisan('genalpha:erase-withdrawn --dry-run')->assertSuccessful();
        $this->assertNotNull($gone->fresh()->first_name, 'a dry run deleted');

        $this->artisan('genalpha:erase-withdrawn')->assertSuccessful();
        $this->assertNull($gone->fresh()->first_name);
        $this->assertNull(Guardian::where('registration_id', $gone->id)->first());
        $this->assertNotNull($stays->fresh()->first_name);
        $this->assertNull(Registration::anyEvent()->where('event_id', $other->id)->sole()->first_name);

        $entries = AuditLog::where('action', 'registration.erase')->count();
        $this->artisan('genalpha:erase-withdrawn')->assertSuccessful();
        $this->assertSame($entries, AuditLog::where('action', 'registration.erase')->count(), 'it ran again on the same people');
    }

    /** Another organisation's event, with one withdrawn teen. */
    private function otherEvent(): Event
    {
        $org = Organisation::create(['name' => 'Second School', 'slug' => 'second']);
        $event = Event::create(['slug' => 'second-day', 'name' => 'Second Day', 'organisation_id' => $org->id, 'status' => Event::PUBLISHED, 'settings' => ['name' => 'Second Day', 'date' => '2027-01-20']]);
        Registration::create(['event_id' => $event->id, 'role' => 'teen', 'status' => 'withdrawn', 'code' => 'T-9901', 'first_name' => 'Theirs', 'age' => 15]);

        return $event;
    }
}
