<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guardian;
use App\Models\IdeaCard;
use App\Models\OutboundMessage;
use App\Models\Registration;
use App\Models\User;
use App\Services\BackupService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Tests\TestCase;

/** Roadmap v3, K1-K2: system-written alerts for organisers, with codes and team numbers only. */
class StaffNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        DatabaseNotification::query()->delete();
    }

    private function user(string $role): User
    {
        return User::withRole($role)->firstOrFail();
    }

    private function feed(User $user): array
    {
        return $this->actingAs($user)->getJson('/notifications')->assertOk()->json();
    }

    public function test_a_flagged_card_alerts_organisers_without_saying_what_it_said(): void
    {
        $team = Event::current()->teams()->orderBy('number')->first();
        $card = IdeaCard::create(['team_id' => $team->id, 'text' => 'text me on 0712 345 678', 'flags' => ['phone']]);
        $card->update(['text' => 'text me on 0712 345 679', 'flags' => ['phone']]);

        foreach (['organiser', 'safeguarding_lead'] as $role) {
            $feed = $this->feed($this->user($role));
            $this->assertSame(1, $feed['unread']);
            $this->assertSame("Team {$team->number}: an idea card to check", $feed['data'][0]['title']);
            $this->assertStringContainsString('Phone number', $feed['data'][0]['message']);
            $this->assertStringNotContainsString('0712', json_encode($feed));
        }
        $this->assertSame(0, $this->feed($this->user('judge'))['unread']);
        $this->assertSame(0, $this->feed($this->user('mentor'))['unread']);
    }

    public function test_a_failed_message_and_a_failed_backup_raise_alerts(): void
    {
        OutboundMessage::create(['driver' => 'test', 'to' => '+254700000000', 'body' => 'x', 'status' => 'failed']);
        OutboundMessage::create(['driver' => 'test', 'to' => '+254700000001', 'body' => 'y', 'status' => 'failed']);
        config(['genalpha.backup_password' => 'x', 'genalpha.backup_dir' => '/proc/genalpha-not-writable/backups']);
        try {
            app(BackupService::class)->run();
        } catch (\Throwable) {
        }

        $titles = collect($this->feed($this->user('organiser'))['data'])->pluck('title')->all();
        $this->assertSame(1, collect($titles)->filter(fn ($t) => $t === 'A message did not send')->count(), 'one per hour, not one per message');
        $this->assertContains('The backup failed', $titles);
    }

    public function test_judges_far_apart_raise_one_alert_per_team(): void
    {
        $team = Event::current()->teams()->orderBy('number')->first();
        $judges = [$this->user('judge'), User::factory()->create(['role' => 'judge'])];
        foreach ($judges as $i => $judge) {
            $criteria = collect(config('event.criteria'))->map(fn () => $i === 0 ? 1 : 5)->all();
            $this->actingAs($judge)->post('/judge/scores', ['team_id' => $team->id, 'criteria' => $criteria])->assertRedirect();
        }

        $feed = $this->feed($this->user('organiser'));
        $this->assertSame(1, collect($feed['data'])->where('kind', 'spread')->count());
        $this->assertSame("Team {$team->number}: judges far apart", collect($feed['data'])->firstWhere('kind', 'spread')['title']);
    }

    public function test_consent_waiting_two_days_is_raised_once_a_day(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 10)); // before the event: once it is over, nobody is chased
        $teen = Registration::where('role', 'teen')->whereHas('guardian', fn ($q) => $q->where('consent_status', 'pending'))->firstOrFail();
        Registration::query()->whereKey($teen->id)->update(['created_at' => now()->subHours(50)]);

        $this->artisan('genalpha:alerts')->assertSuccessful();
        $this->artisan('genalpha:alerts')->assertSuccessful();

        $feed = $this->feed($this->user('organiser'));
        $consent = collect($feed['data'])->where('kind', 'consent');
        $this->assertCount(1, $consent);
        $this->assertStringContainsString('waiting over 48 hours', $consent->first()['title']);
        $this->assertStringNotContainsString((string) Guardian::first()->phone, json_encode($feed));
    }

    public function test_marking_read_is_per_person_and_only_your_own(): void
    {
        $team = Event::current()->teams()->orderBy('number')->first();
        IdeaCard::create(['team_id' => $team->id, 'text' => 'x', 'flags' => ['link']]);
        $organiser = $this->user('organiser');
        $id = $this->feed($organiser)['data'][0]['id'];
        $theirs = $this->feed($this->user('safeguarding_lead'))['data'][0]['id'];

        $this->actingAs($organiser)->postJson("/notifications/{$theirs}/read")->assertNotFound();
        $this->actingAs($organiser)->postJson("/notifications/{$id}/read")->assertOk();
        $this->assertSame(0, $this->feed($organiser)['unread']);
        $this->assertSame(1, $this->feed($this->user('safeguarding_lead'))['unread']);

        $this->actingAs($this->user('safeguarding_lead'))->postJson('/notifications/read')->assertOk();
        $this->assertSame(0, $this->feed($this->user('safeguarding_lead'))['unread']);
        $this->getJson('/notifications')->assertOk(); // still signed in as the lead
        auth()->logout();
        $this->getJson('/notifications')->assertUnauthorized();
    }

    public function test_alerts_are_system_written_and_cannot_be_answered(): void
    {
        $this->assertSame(['GET', 'HEAD'], app('router')->getRoutes()->getByName('notifications')->methods());
        foreach (app('router')->getRoutes() as $route) {
            $this->assertStringNotContainsString('reply', $route->uri());
        }
    }
}
