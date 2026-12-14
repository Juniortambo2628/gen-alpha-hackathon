<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\DeckAnswer;
use App\Models\Event;
use App\Models\LiveState;
use App\Models\Registration;
use App\Models\Team;
use App\Models\TeamDevice;
use App\Models\User;
use App\Services\Deck;
use App\Services\TeamDraw;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Teams made and changed by hand, teams of one, and the team's own name (DECISIONS 107). */
class ManualTeamsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function organiser(): User
    {
        return User::where('role', 'organiser')->firstOrFail();
    }

    private function team(int $number): Team
    {
        return Event::current()->teams()->where('number', $number)->firstOrFail();
    }

    public function test_an_organiser_adds_a_team_and_moves_a_teen_into_it(): void
    {
        $org = $this->organiser();
        $last = (int) Event::current()->teams()->max('number');

        $this->actingAs($org)->post('/admin/teams')->assertSessionHas('success');
        $new = $this->team($last + 1);
        $this->assertNotEmpty($new->join_code);
        $this->assertSame('team.created', AuditLog::latest('id')->first()->action);

        // The teen's phone on the old team stops there, and they stop being its rep.
        $old = $this->team(1);
        $teen = $old->teens()->orderBy('code')->firstOrFail();
        $old->forceFill(['rep_registration_id' => $teen->id])->save();
        [$device] = TeamDevice::issue($old, $teen);

        $this->actingAs($org)->post("/admin/teams/members/{$teen->id}", ['team_id' => $new->id])->assertSessionHas('success');
        $this->assertSame($new->id, $teen->fresh()->team_id);
        $this->assertModelMissing($device);
        $this->assertNull($old->fresh()->rep_registration_id);
        $log = AuditLog::where('action', 'team.member')->latest('id')->first();
        $this->assertSame($new->number, $log->meta['team']);

        // A team of one shows on the Teams page, by code.
        $this->actingAs($org)->get('/admin/teams')->assertInertia(fn ($p) => $p
            ->where('teams.'.($last).'.teens', [['id' => $teen->id, 'code' => $teen->code, 'group' => null]]));

        // Off the teams, then listed under Not on a team.
        $this->actingAs($org)->post("/admin/teams/members/{$teen->id}", ['team_id' => null])->assertSessionHas('success');
        $this->assertNull($teen->fresh()->team_id);
        $this->actingAs($org)->get('/admin/teams')->assertInertia(fn ($p) => $p
            ->where('unplaced.teens', fn ($list) => collect($list)->contains('code', $teen->code)));
    }

    public function test_only_confirmed_hackathon_teens_and_cleared_adults_can_be_moved(): void
    {
        $org = $this->organiser();
        $to = $this->team(2);
        $event = Event::current();

        $child = $event->registrations()->where('role', 'teen')->firstOrFail();
        $child->forceFill(['age_track' => '9-12', 'team_id' => null])->save();
        $this->actingAs($org)->post("/admin/teams/members/{$child->id}", ['team_id' => $to->id])->assertSessionHas('error');
        $this->assertNull($child->fresh()->team_id);

        $uncleared = $event->registrations()->whereIn('role', Registration::TEAM_ADULT_ROLES)->where('cleared', false)->firstOrFail();
        $this->actingAs($org)->post("/admin/teams/members/{$uncleared->id}", ['team_id' => $to->id])->assertSessionHas('error');
        $this->assertNotSame($to->id, $uncleared->fresh()->team_id);

        $cleared = $event->registrations()->whereIn('role', Registration::TEAM_ADULT_ROLES)->where('cleared', true)
            ->whereIn('status', ['confirmed', 'checked_in'])->firstOrFail();
        $this->actingAs($org)->post("/admin/teams/members/{$cleared->id}", ['team_id' => $to->id])->assertSessionHas('success');
        $this->assertSame($to->id, $cleared->fresh()->team_id);

        $teen = $to->teens()->firstOrFail();
        $this->actingAs($org)->post("/admin/teams/members/{$teen->id}", ['team_id' => 999999])->assertSessionHasErrors('team_id');
    }

    public function test_only_an_empty_team_can_be_taken_away_and_its_mentors_are_freed(): void
    {
        $org = $this->organiser();
        $team = $this->team(1);
        $this->actingAs($org)->delete("/admin/teams/{$team->id}")->assertSessionHas('error');
        $this->assertModelExists($team);

        $mentor = User::where('role', 'mentor')->firstOrFail();
        $mentor->forceFill(['team_id' => $team->id])->save();
        $team->members()->update(['team_id' => null]);
        $this->actingAs($org)->delete("/admin/teams/{$team->id}")->assertSessionHas('success');
        $this->assertModelMissing($team);
        $this->assertNull($mentor->fresh()->team_id);
        $this->assertSame('team.removed', AuditLog::latest('id')->first()->action);
    }

    public function test_judges_and_mentors_cannot_change_teams(): void
    {
        $team = $this->team(1);
        $teen = $team->teens()->firstOrFail();
        foreach (['judge', 'mentor'] as $role) {
            $user = User::where('role', $role)->firstOrFail();
            $this->actingAs($user)->post('/admin/teams')->assertForbidden();
            $this->actingAs($user)->post("/admin/teams/members/{$teen->id}", ['team_id' => null])->assertForbidden();
            $this->actingAs($user)->delete("/admin/teams/{$team->id}")->assertForbidden();
        }
        $this->assertSame($team->id, $teen->fresh()->team_id);
    }

    public function test_teams_can_be_one_teen_and_the_draw_takes_a_size_for_one_run(): void
    {
        $this->assertSame(1, Event::current()->setting('team_size.min'));
        $this->assertSame(1, TeamDraw::teamCount(1, 1, 8));
        $this->assertSame(2, TeamDraw::teamCount(9, 1, 8));

        $event = Event::current();
        $event->registrations()->where('role', 'teen')->update(['team_id' => null]);
        $event->registrations()->where('role', 'teen')->where(fn ($q) => $q->whereNull('age_track')->orWhere('age_track', '13-17'))
            ->limit(3)->update(['status' => 'checked_in']);
        $this->actingAs($this->organiser())->post('/admin/teams/draw', ['max' => 1])->assertSessionHas('success');
        $this->assertSame(3, $event->teams()->count());
        $this->assertTrue($event->teams()->withCount('teens')->get()->every(fn ($t) => $t->teens_count === 1));

        $this->actingAs($this->organiser())->post('/admin/teams/draw', ['max' => 0])->assertSessionHasErrors('max');
    }

    public function test_a_team_can_type_its_own_name_and_organisers_see_it(): void
    {
        $team = $this->team(1);
        $teen = $team->teens()->orderBy('code')->firstOrFail();
        $teen->forceFill(['status' => 'checked_in'])->issuePass();
        $teen->save();
        $this->post("/pass/{$teen->qr_token}/join")->assertRedirect('/team');
        $live = LiveState::for(Event::current());
        $n = count(Event::current()->phases());
        $live->apply('start', $n);
        foreach (range(1, $n) as $_) {
            $live->apply('next', $n);
        }

        $field = collect(collect(Deck::template('shape')['steps'])->firstWhere('key', 'team')['fields'])->firstWhere('key', 'name');
        $this->assertTrue($field['custom']);

        $v = (int) DeckAnswer::where('team_id', $team->id)->where('field', 'name')->value('version');
        $this->postJson('/team/deck', ['step' => 'team', 'field' => 'name', 'value' => 'The Night Owls', 'version' => $v])->assertOk();
        $this->assertSame('The Night Owls', DeckAnswer::where('team_id', $team->id)->where('field', 'name')->value('value'));

        // Too long, or odd characters, is refused; a listed name still works.
        $this->postJson('/team/deck', ['step' => 'team', 'field' => 'name', 'value' => str_repeat('A', 31), 'version' => $v + 1])->assertUnprocessable();
        $this->postJson('/team/deck', ['step' => 'team', 'field' => 'name', 'value' => '<b>Owls</b>', 'version' => $v + 1])->assertUnprocessable();

        // A phone number in a made-up name is flagged for the organisers, like any typed answer.
        $this->postJson('/team/deck', ['step' => 'team', 'field' => 'name', 'value' => 'Call 0712 345 678', 'version' => $v + 1])->assertOk();
        $this->assertNotEmpty(DeckAnswer::where('team_id', $team->id)->where('field', 'name')->value('flags'));
        $this->postJson('/team/deck', ['step' => 'team', 'field' => 'name', 'value' => 'Fair Play Squad', 'version' => $v + 2])->assertOk();
        $this->assertNull(DeckAnswer::where('team_id', $team->id)->where('field', 'name')->value('flags'));

        $this->actingAs($this->organiser())->get('/admin/teams')->assertInertia(fn ($p) => $p->where('teams.0.name', 'Fair Play Squad'));
    }
}
