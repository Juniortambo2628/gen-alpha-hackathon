<?php

namespace Tests\Feature;

use App\Models\ConsentGrant;
use App\Models\ConsentToken;
use App\Models\DeclarationLine;
use App\Models\Event;
use App\Models\ExpectedChild;
use App\Models\Guardian;
use App\Models\Household;
use App\Models\IdeaCard;
use App\Models\Kiosk;
use App\Models\Organisation;
use App\Models\Rating;
use App\Models\Registration;
use App\Models\Score;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Tenancy, stage 3 (ROADMAP-V5 B1, DECISIONS 119): one event never sees another's records, by query, by link or by
 * form. The other event belongs to another organisation and has one of everything. Made-up people only.
 */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Event $home;

    private Event $other;

    /** @var array<class-string<Model>, Model> the other event's records */
    private array $theirs = [];

    private string $consentLink;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->home = Event::current();
        $org = Organisation::create(['name' => 'Sample Academy', 'slug' => 'sample-academy']);
        $this->other = Event::create(['organisation_id' => $org->id, 'slug' => 'innovation-day', 'name' => 'Innovation Day',
            'settings' => array_merge($this->home->settings, ['slug' => 'innovation-day', 'name' => 'Innovation Day'])]);

        Event::use($this->other);
        $team = Team::create(['number' => 1, 'stream' => 'shape', 'join_code' => 'ZZTOP9']);
        $household = Household::create([
            'code' => Household::nextCode($this->other->id), 'source' => 'online', 'parent_first_name' => 'Amina', 'parent_last_name' => 'Other',
            'parent_phone' => '+254712000901', 'relationship' => 'mother', 'residence' => 'Nairobi', 'emergency_name' => 'Amina Other',
            'emergency_phone' => '+254712000901', 'parent_accompanies' => true, 'media_consent' => 'opt_in', 'participation_ack' => true,
            'safeguarding_ack' => true, 'privacy_ack' => true, 'signed_name' => 'Amina Other', 'signed_on' => now()->toDateString(),
        ]);
        $grant = ConsentGrant::create(['code' => ConsentGrant::nextCode($this->other->id), 'source' => 'online', 'school' => 'Other School',
            'rep_name' => 'Other Rep', 'rep_role' => 'teacher', 'rep_phone' => '+254712000902', 'media_consent' => 'opt_in', 'signed_name' => 'Other Rep',
            'signed_on' => now()->toDateString()]);
        $teen = new Registration(['role' => 'teen', 'status' => 'confirmed', 'code' => Registration::nextCode($this->other->id, 'teen'),
            'first_name' => 'Othername', 'child_name' => 'Othername Example', 'age' => 14, 'team_id' => $team->id, 'household_id' => $household->id,
            'joining_mode' => 'in_person']);
        $teen->issuePass();
        $teen->save();
        $guardian = Guardian::create(['registration_id' => $teen->id, 'name' => 'Amina Other', 'phone' => '+254712000901', 'consent_status' => 'pending']);
        [, $this->consentLink] = [null, Str::random(40)];
        ConsentToken::create(['guardian_id' => $guardian->id, 'token_hash' => hash('sha256', $this->consentLink), 'expires_at' => now()->addDay()]);
        $this->theirs = [
            Team::class => $team,
            Registration::class => $teen,
            Household::class => $household,
            ConsentGrant::class => $grant,
            Guardian::class => $guardian,
            ExpectedChild::class => ExpectedChild::create(['code' => ExpectedChild::nextCode($this->other->id), 'child_name' => 'Othername Example', 'note' => 'Other School']),
            Kiosk::class => Kiosk::make($this->other, 'Other Door', null)[0],
            Rating::class => Rating::create(['team_id' => $team->id, 'clause' => 'c10', 'colour' => 'red', 'reason' => 'Other event']),
            IdeaCard::class => IdeaCard::create(['team_id' => $team->id, 'text' => 'Other event card']),
            DeclarationLine::class => DeclarationLine::create(['team_id' => $team->id, 'text' => 'We ask that the other event stays apart.']),
            Score::class => tap(new Score, fn ($s) => $s->forceFill(['team_id' => $team->id, 'user_id' => User::withRole('judge', $this->home)->value('id'), 'criteria' => [], 'total' => 3, 'round' => 'deck'])->save()),
        ];
        Event::forgetCurrent();
    }

    private function as(string $role)
    {
        $user = User::withRole($role)->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();

        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_queries_see_only_the_current_events_records(): void
    {
        foreach ($this->theirs as $class => $record) {
            $this->assertNull($class::query()->find($record->getKey()), "{$class} leaks into the home event");
            $this->assertNotNull($class::anyEvent()->find($record->getKey()), "{$class} is still there");
        }
        $this->assertSame(DB::table('registrations')->where('event_id', $this->home->id)->count(), Registration::count());
        $this->assertSame(DB::table('teams')->where('event_id', $this->home->id)->count(), Team::count());

        // And the other way round.
        Event::use($this->other);
        $this->assertSame(1, Team::count());
        $this->assertSame(1, Registration::count());
        $this->assertSame(['Other event'], Rating::query()->pluck('reason')->all());
        $this->assertSame(1, Guardian::count());
        $this->assertSame(1, ConsentToken::count());
    }

    public function test_new_records_join_the_current_event(): void
    {
        Event::use($this->other);
        $team = Team::create(['number' => 2, 'stream' => 'shape']);
        $this->assertSame($this->other->id, $team->event_id);
        Event::forgetCurrent();
        $this->assertNull(Team::query()->find($team->id));
    }

    /** Every route that takes a record, called by staff of the home event with the other event's record: never found. */
    public function test_no_route_reaches_another_events_record(): void
    {
        $tried = 0;
        foreach (Route::getRoutes() as $route) {
            $params = [];
            foreach ($route->signatureParameters(['subClass' => UrlRoutable::class]) as $p) {
                $class = $p->getType()?->getName();
                if (isset($this->theirs[$class])) {
                    $params[$p->getName()] = $this->theirs[$class]->getRouteKey();
                }
            }
            if (! $params || count($params) !== count($route->parameterNames())) {
                continue;
            }
            $uri = '/'.ltrim(preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $params[$m[1]], $route->uri()), '/');
            $role = str_starts_with($route->uri(), 'mentor') ? 'mentor' : (str_starts_with($route->uri(), 'judge') ? 'judge' : 'organiser');
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $status = $this->as($role)->call($method, $uri, ['team_id' => $this->theirs[Team::class]->id])->getStatusCode();
                $this->assertContains($status, [403, 404], "{$method} {$uri} as {$role} answered {$status}");
                $tried++;
            }
        }
        $this->assertGreaterThanOrEqual(25, $tried);
        // Nothing of theirs changed.
        Event::use($this->other);
        $this->assertSame(1, Team::count());
        $this->assertSame('red', Rating::first()->colour);
        $this->assertNull(Rating::first()->confirmed_at);
    }

    public function test_forms_cannot_point_at_another_events_team(): void
    {
        $team = $this->theirs[Team::class];
        $this->as('mentor')->post('/mentor/lines', ['team_id' => $team->id, 'text' => 'We ask that this does not land.'])->assertSessionHasErrors();
        $this->as('mentor')->post('/mentor/nudge', ['team_id' => $team->id, 'nudge' => 'keep_going'])->assertSessionHasErrors();
        Event::use($this->other);
        $this->assertSame(1, DeclarationLine::count());
    }

    public function test_a_team_code_from_another_event_does_not_join(): void
    {
        $this->post('/join', ['join_code' => 'ZZTOP9'])->assertSessionHasErrors();
        // Through the other event's link, it does.
        $this->get('/e/innovation-day/join');
        $this->post('/join', ['join_code' => 'ZZTOP9'], ['X-Hatua-Event' => 'innovation-day'])->assertSessionHasNoErrors();
    }

    public function test_a_parents_link_opens_its_own_event(): void
    {
        $this->get('/consent/'.$this->consentLink)->assertOk()->assertInertia(fn ($p) => $p->component('Public/Consent')
            ->where('teen.firstName', 'Othername')->where('eventSlug', 'innovation-day'));
    }

    public function test_reset_clears_only_the_installs_event(): void
    {
        config(['genalpha.seed_demo_data' => false]);
        Artisan::call('genalpha:reset-registrations', ['--force' => true]);
        $this->assertSame(0, DB::table('registrations')->where('event_id', $this->home->id)->count());
        $this->assertSame(0, DB::table('teams')->where('event_id', $this->home->id)->count());
        Event::use($this->other);
        foreach ($this->theirs as $class => $record) {
            $this->assertNotNull($class::query()->find($record->getKey()), "reset removed the other event's {$class}");
        }
    }
}
