<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\SiteContent;
use App\Models\Team;
use App\Models\User;
use App\Services\Deck;
use App\Services\TeamDraw;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The event builder, stage 2 (ROADMAP-V5 B3, DECISIONS 126): tracks, the challenge brief and per-event wording. */
class ChallengeTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->event = Event::current();
    }

    private function organiser(): User
    {
        $user = User::withRole('organiser')->firstOrFail();
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    private function payload(array $over = []): array
    {
        return array_merge([
            'tracks' => [
                ['key' => 'shape', 'label' => 'Shape the law', 'question' => config('decks.shape.question'), 'deck' => 'shape'],
            ],
            'background' => '',
            'resources' => [],
            'copy' => [],
        ], $over);
    }

    private function save(array $over = [])
    {
        return $this->actingAs($this->organiser())->post('/admin/event/challenge', $this->payload($over));
    }

    private function twoTracks(): array
    {
        return ['tracks' => [
            ['key' => 'shape', 'label' => 'Shape the law', 'question' => config('decks.shape.question'), 'deck' => 'shape'],
            ['key' => 'housing', 'label' => 'Fair housing', 'question' => 'How can the law help young people find a safe home?', 'deck' => 'protect'],
        ]];
    }

    private function fresh(): Event
    {
        Event::forgetCurrent();
        $event = Event::findOrFail($this->event->id);
        Event::use($event);

        return $event;
    }

    public function test_genalpha_reads_as_before_and_saving_the_page_unchanged_stores_nothing(): void
    {
        $tracks = $this->event->tracks();
        $this->assertCount(1, $tracks);
        $this->assertSame(['key' => 'shape', 'label' => 'Shape the law', 'deck' => 'shape', 'own' => false], array_diff_key($tracks[0], ['question' => 1]));
        $this->assertSame(config('decks.shape.label'), Deck::template('shape')['label'], 'The deck keeps its own long label');

        $this->save()->assertSessionHasNoErrors()->assertSessionHas('success', 'Nothing to save: the challenge is as it was.');
        $event = $this->fresh();
        $this->assertArrayNotHasKey('tracks', $event->overrides ?? []);
        $this->assertArrayNotHasKey('copy', $event->overrides ?? []);
        $this->assertArrayNotHasKey('challenge_brief', $event->overrides ?? []);
        $this->assertSame('Team 1', $event->teams()->where('number', 1)->first()->label());

        $this->get('/how-it-works')->assertInertia(fn (Assert $p) => $p->where('challenge', null));
    }

    public function test_the_page_shows_tracks_decks_and_the_standard_wording(): void
    {
        $this->actingAs($this->organiser())->get('/admin/event/challenge')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Admin/Challenge')
            ->where('tracks.0.key', 'shape')
            ->where('tracks.0.teams', $this->event->teams()->where('stream', 'shape')->count())
            ->has('decks.protect.steps')
            ->where('copy.0.page', 'home')->where('copy.0.field', 'title')->where('copy.0.value', '')
            ->where('copy.0.standard', SiteContent::where('key', 'home')->first()->value['title']));
    }

    public function test_a_second_track_has_its_own_name_question_and_deck(): void
    {
        $this->save($this->twoTracks())->assertSessionHasNoErrors()->assertSessionHas('success', 'Challenge saved.');
        $event = $this->fresh();
        $this->assertCount(2, $event->tracks());

        $tpl = Deck::template('housing');
        $this->assertSame('Fair housing', $tpl['label']);
        $this->assertSame('How can the law help young people find a safe home?', $tpl['question']);
        $this->assertSame(array_column(config('decks.protect.steps'), 'key'), array_column($tpl['steps'], 'key'));

        // With two tracks a team's label says which; the deck decides whether it rates the clauses.
        $team = Team::create(['event_id' => $event->id, 'number' => 99, 'stream' => 'housing']);
        $this->assertSame('Team 99 · Fair housing', $team->label());
        $this->assertSame('Fair housing', $team->trackLabel());
        $this->assertTrue($team->rates(), 'The protect deck rates the clauses');
        $this->assertSame('Team 1 · Shape the law', $event->teams()->where('number', 1)->first()->label());

        $this->assertDatabaseHas('audit_logs', ['action' => 'event.challenge']);
    }

    public function test_new_teams_take_the_tracks_in_turn(): void
    {
        $this->save($this->twoTracks())->assertSessionHasNoErrors();
        $event = $this->fresh();
        app(TeamDraw::class)->run($event, true, 7);
        $streams = $event->teams()->orderBy('number')->pluck('stream')->all();
        $this->assertGreaterThan(2, count($streams));
        foreach ($streams as $i => $stream) {
            $this->assertSame($i % 2 === 0 ? 'shape' : 'housing', $stream, 'Team '.($i + 1));
        }

        $max = (int) $event->teams()->max('number');
        $this->actingAs($this->organiser())->post('/admin/teams', ['count' => 2])->assertSessionHasNoErrors();
        $this->assertSame(
            [$max + 1 => $event->trackFor($max + 1), $max + 2 => $event->trackFor($max + 2)],
            $event->teams()->where('number', '>', $max)->pluck('stream', 'number')->all(),
        );
    }

    public function test_a_track_with_teams_cannot_be_removed_or_moved_to_other_steps(): void
    {
        $this->save($this->twoTracks())->assertSessionHasNoErrors();
        Team::create(['event_id' => $this->event->id, 'number' => 99, 'stream' => 'housing']);

        $this->save(['tracks' => [$this->twoTracks()['tracks'][0]]])->assertSessionHasErrors(['tracks' => '1 team is on Fair housing. Move them first, or keep the track.']);
        $moved = $this->twoTracks();
        $moved['tracks'][1]['deck'] = 'participate';
        $this->save($moved)->assertSessionHasErrors('tracks');
        $this->assertCount(2, $this->fresh()->tracks(), 'Nothing changed');

        // Renaming it and changing its question is fine.
        $renamed = $this->twoTracks();
        $renamed['tracks'][1]['label'] = 'A safe home';
        $this->save($renamed)->assertSessionHasNoErrors();
        $this->assertSame('A safe home', $this->fresh()->track('housing')['label']);
    }

    public function test_bad_tracks_and_links_are_refused(): void
    {
        $twins = $this->twoTracks();
        $twins['tracks'][1]['key'] = 'shape';
        $this->save($twins)->assertSessionHasErrors('tracks.1.key');
        $this->save(['tracks' => [['key' => 'Bad Key', 'label' => 'X', 'deck' => 'shape']]])->assertSessionHasErrors('tracks.0.key');
        $this->save(['tracks' => [['key' => 'x', 'label' => 'X', 'deck' => 'novel']]])->assertSessionHasErrors('tracks.0.deck');
        $this->save(['tracks' => []])->assertSessionHasErrors('tracks');
        $this->save(['resources' => [['label' => 'Bill', 'url' => 'javascript:alert(1)']]])->assertSessionHasErrors('resources.0.url');
        $this->save(['resources' => [['label' => 'Bill', 'url' => 'http://example.org']]])->assertSessionHasErrors('resources.0.url');
    }

    public function test_the_brief_shows_on_how_it_works(): void
    {
        $this->save([...$this->twoTracks(),
            'background' => "First paragraph.\n\nSecond paragraph.",
            'resources' => [['label' => 'The Bill', 'url' => 'https://example.org/bill.pdf']],
        ])->assertSessionHasNoErrors();

        $this->get('/how-it-works')->assertInertia(fn (Assert $p) => $p
            ->where('challenge.background', "First paragraph.\n\nSecond paragraph.")
            ->where('challenge.resources.0.url', 'https://example.org/bill.pdf')
            ->where('challenge.tracks.1.label', 'Fair housing'));
    }

    public function test_the_events_own_wording_replaces_the_copy_in_every_language(): void
    {
        $intro = SiteContent::get('home')['intro'];
        $this->save(['copy' => [
            'home' => ['title' => 'Housing day at {hall}. *Have your say.*', 'intro' => '  '],
            'privacy' => ['title' => 'Not editable'],
        ]])->assertSessionHasNoErrors();
        $event = $this->fresh();
        $this->assertSame(['home' => ['title' => 'Housing day at {hall}. *Have your say.*']], $event->overrides['copy'], 'Empty boxes and other pages are not kept');

        $hall = $event->setting('hall');
        $this->assertSame("Housing day at $hall. *Have your say.*", SiteContent::get('home')['title']);
        $this->assertSame($intro, SiteContent::get('home')['intro'], 'An empty box keeps the standard wording');
        app()->setLocale('sw');
        $this->assertSame("Housing day at $hall. *Have your say.*", SiteContent::get('home')['title']);
        app()->setLocale('en');
    }

    public function test_saving_the_challenge_keeps_other_settings(): void
    {
        $this->event->applyOverrides(['shortlist' => 3]);
        $this->save(['copy' => ['how' => ['title' => 'Our own title']]])->assertSessionHasNoErrors();
        $event = $this->fresh();
        $this->assertSame(3, $event->setting('shortlist'));
        $this->assertSame('Our own title', $event->setting('copy.how.title'));

        $this->save()->assertSessionHasNoErrors();
        $event = $this->fresh();
        $this->assertSame(3, $event->setting('shortlist'));
        $this->assertNull($event->setting('copy'), 'Clearing the box goes back to the standard wording');
    }

    public function test_only_organisers_open_the_page(): void
    {
        $judge = User::withRole('judge')->firstOrFail();
        $this->actingAs($judge)->get('/admin/event/challenge')->assertForbidden();
        $this->actingAs($judge)->post('/admin/event/challenge', $this->payload())->assertForbidden();
    }
}
