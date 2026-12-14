<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Team;
use App\Models\User;
use App\Services\TeamDraw;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** ROADMAP-V5 A5: random draw or groups as teams, keep groups together, spread schools, locked teams, whole groups. */
class TeamDrawOptionsTest extends TestCase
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

    private function school(string $code): int
    {
        return DB::table('consent_grants')->insertGetId([
            'event_id' => Event::current()->id, 'code' => $code, 'source' => 'desk', 'school' => 'x', 'rep_name' => 'x',
            'rep_role' => 'teacher', 'rep_phone' => 'x', 'media_consent' => 'opt_in', 'signed_name' => 'x', 'signed_on' => now()->toDateString(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Checked-in teens in the draw, with $sizes[i] of them put in school group i; the rest have no group. */
    private function pool(array $sizes): array
    {
        $this->checkInEveryone();
        $teens = Event::current()->registrations()->where('role', 'teen')->where('status', 'checked_in')
            ->where(fn ($q) => $q->whereNull('age_track')->orWhereIn('age_track', ['13-17', '18+']))->orderBy('id')->get();
        $this->assertGreaterThanOrEqual(array_sum($sizes), $teens->count(), 'demo data has enough checked-in teens');
        Registration::query()->whereIn('id', $teens->pluck('id'))->update(['household_id' => null, 'consent_grant_id' => null]);
        $groups = [];
        $offset = 0;
        foreach ($sizes as $i => $n) {
            $id = $this->school(sprintf('S-%04d', 9000 + $i));
            $ids = $teens->slice($offset, $n)->pluck('id');
            Registration::query()->whereIn('id', $ids)->update(['consent_grant_id' => $id]);
            $groups['S'.$id] = $ids->all();
            $offset += $n;
        }

        return ['groups' => $groups, 'total' => $teens->count()];
    }

    /** Every confirmed teen in the hackathon tracks is checked in, as on the day. */
    private function checkInEveryone(): void
    {
        Event::current()->registrations()->where('role', 'teen')->where('status', 'confirmed')
            ->where(fn ($q) => $q->whereNull('age_track')->orWhereIn('age_track', ['13-17', '18+']))
            ->update(['status' => 'checked_in', 'checked_in_at' => now()]);
    }

    private function teamOf(int $registrationId): ?int
    {
        return Registration::find($registrationId)->team_id;
    }

    public function test_split_is_even(): void
    {
        $this->assertSame([5, 4], array_map('count', TeamDraw::split(range(1, 9), 8)));
        $this->assertSame([3, 3, 3], array_map('count', TeamDraw::split(range(1, 9), 3)));
        $this->assertSame([], TeamDraw::split([], 8));
    }

    public function test_groups_as_teams_makes_one_team_per_group_and_splits_a_big_one(): void
    {
        ['groups' => $groups, 'total' => $total] = $this->pool([3, 4, 10]);
        $this->actingAs($this->organiser())->post('/admin/teams/draw', ['mode' => 'groups', 'max' => 8])->assertSessionHas('success');

        [$a, $b, $c] = array_values($groups);
        // Each small group is one team of its own.
        $this->assertCount(1, collect($a)->map(fn ($id) => $this->teamOf($id))->unique());
        $this->assertCount(1, collect($b)->map(fn ($id) => $this->teamOf($id))->unique());
        $this->assertNotEquals($this->teamOf($a[0]), $this->teamOf($b[0]));
        // A group of 10 at most 8 a team: two teams of 5.
        $this->assertSame([5, 5], collect($c)->groupBy(fn ($id) => $this->teamOf($id))->map->count()->values()->sort()->values()->all());
        // Nobody with a group shares a team with another group.
        foreach (Event::current()->teams as $team) {
            $keys = $team->teens()->get()->map->groupKey()->unique();
            $this->assertCount(1, $keys, "Team {$team->number} mixes groups");
        }
        $this->assertSame('groups', AuditLog::where('action', 'team.draw')->latest('id')->first()->meta['mode']);
        $this->assertSame($total, Registration::whereNotNull('team_id')->where('role', 'teen')->where('status', 'checked_in')
            ->where(fn ($q) => $q->whereNull('age_track')->orWhereIn('age_track', ['13-17', '18+']))->count());
    }

    public function test_a_random_draw_can_keep_groups_together(): void
    {
        ['groups' => $groups] = $this->pool([3, 2, 4]);
        $this->actingAs($this->organiser())->post('/admin/teams/draw', ['mode' => 'random', 'keep_groups' => true, 'max' => 6])->assertSessionHas('success');
        foreach ($groups as $ids) {
            $this->assertCount(1, collect($ids)->map(fn ($id) => $this->teamOf($id))->unique(), 'a group stays on one team');
        }
        foreach (Event::current()->teams as $team) {
            $this->assertLessThanOrEqual(6, $team->teens()->count());
        }
    }

    public function test_a_random_draw_can_spread_a_school_across_teams(): void
    {
        ['groups' => $groups] = $this->pool([6]);
        $this->actingAs($this->organiser())->post('/admin/teams/draw', ['mode' => 'random', 'spread_schools' => true, 'max' => 4])->assertSessionHas('success');
        $teams = Event::current()->teams()->count();
        $ids = array_values($groups)[0];
        $this->assertSame(min(6, $teams), collect($ids)->map(fn ($id) => $this->teamOf($id))->unique()->count(), 'one school, as many teams as can be');
    }

    public function test_a_new_draw_leaves_a_locked_team_alone(): void
    {
        $org = $this->organiser();
        $this->checkInEveryone();
        $this->actingAs($org)->post('/admin/teams/draw', ['max' => 5]);
        $team = Event::current()->teams()->orderBy('number')->firstOrFail();
        $members = $team->members()->pluck('id')->sort()->values()->all();
        $mentor = User::where('role', 'mentor')->firstOrFail();
        $mentor->forceFill(['team_id' => $team->id])->save();

        $this->actingAs($org)->post("/admin/teams/{$team->id}/lock", ['locked' => true])->assertSessionHas('success');
        $this->assertTrue($team->fresh()->locked);
        $this->assertTrue(AuditLog::where('action', 'team.locked')->exists());

        $this->actingAs($org)->post('/admin/teams/draw', ['max' => 3])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'The locked team stayed as it was.'));
        $this->assertNotNull($team->fresh(), 'the locked team is still there');
        $this->assertSame($members, $team->members()->pluck('id')->sort()->values()->all());
        $this->assertSame($team->id, $mentor->fresh()->team_id);
        // New teams take the other numbers, and nobody from the locked team is drawn again.
        $numbers = Event::current()->teams()->pluck('number');
        $this->assertSame($numbers->count(), $numbers->unique()->count());
        $this->assertSame(0, Registration::whereIn('id', $members)->where('team_id', '!=', $team->id)->count());

        $this->actingAs($org)->post("/admin/teams/{$team->id}/lock", ['locked' => false]);
        $this->assertFalse($team->fresh()->locked);
    }

    public function test_empty_teams_can_be_made_several_at_once(): void
    {
        Team::query()->delete();
        $this->actingAs($this->organiser())->post('/admin/teams', ['count' => 4])->assertSessionHas('success', 'Added Teams 1 to 4. Move teens or whole groups into them.');
        $this->assertSame([1, 2, 3, 4], Event::current()->teams()->orderBy('number')->pluck('number')->all());
        $this->actingAs($this->organiser())->post('/admin/teams', ['count' => 51])->assertSessionHasErrors('count');
    }

    public function test_a_whole_group_moves_in_one_step(): void
    {
        ['groups' => $groups] = $this->pool([3]);
        $this->actingAs($this->organiser())->post('/admin/teams/draw', ['max' => 2]);
        $key = array_key_first($groups);
        $team = Event::current()->teams()->orderByDesc('number')->firstOrFail();

        $this->actingAs($this->organiser())->post('/admin/teams/groups', ['group' => $key, 'team_id' => $team->id])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'School S-9000 (3) is now in Team '.$team->number));
        foreach ($groups[$key] as $id) {
            $this->assertSame($team->id, $this->teamOf($id));
        }
        $this->actingAs($this->organiser())->post('/admin/teams/groups', ['group' => $key, 'team_id' => null]);
        $this->assertNull($this->teamOf($groups[$key][0]));
        $this->assertSame(2, AuditLog::where('action', 'team.group')->count());
        $this->actingAs($this->organiser())->post('/admin/teams/groups', ['group' => 'H99999'])->assertSessionHas('error');
        $this->actingAs($this->organiser())->post('/admin/teams/groups', ['group' => 'X1'])->assertSessionHasErrors('group');
    }

    public function test_the_teams_page_shows_groups_and_locks_but_only_organisers_change_them(): void
    {
        ['groups' => $groups] = $this->pool([2]);
        $this->actingAs($this->organiser())->post('/admin/teams/draw', ['mode' => 'groups']);
        $this->actingAs($this->organiser())->get('/admin/teams')->assertInertia(fn ($p) => $p
            ->where('groupCount', 1)->where('teams.0.locked', false)
            ->where('teams.0.teens.0.group.label', 'School S-9000'));

        $team = Event::current()->teams()->firstOrFail();
        foreach (['judge', 'mentor'] as $role) {
            $user = User::where('role', $role)->firstOrFail();
            $this->actingAs($user)->post("/admin/teams/{$team->id}/lock", ['locked' => true])->assertForbidden();
            $this->actingAs($user)->post('/admin/teams/groups', ['group' => array_key_first($groups), 'team_id' => null])->assertForbidden();
        }
    }

    public function test_adding_teams_tries_again_when_another_organiser_took_the_number(): void
    {
        $event = Event::current();
        $org = $this->organiser();
        $last = (int) $event->teams()->max('number');
        // Another organiser's team lands between our count and our insert, once.
        $raced = false;
        \App\Models\Team::creating(function ($team) use (&$raced, $event, $last) {
            if (! $raced) {
                $raced = true;
                \Illuminate\Support\Facades\DB::table('teams')->insert(['event_id' => $event->id, 'number' => $last + 1, 'stream' => 'shape', 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        // The first try fails on the taken number (here the rollback takes the other team away too); the second works.
        $this->actingAs($org)->post('/admin/teams', ['count' => 2])->assertRedirect('/admin/teams')->assertSessionHas('success');
        $this->assertTrue($raced);
        $this->assertSame(range(1, $last + 2), $event->teams()->orderBy('number')->pluck('number')->all());
    }
}
