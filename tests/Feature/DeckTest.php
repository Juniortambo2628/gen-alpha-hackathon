<?php

namespace Tests\Feature;

use App\Models\DeckAnswer;
use App\Models\Event;
use App\Models\LiveState;
use App\Models\Registration;
use App\Models\Team;
use App\Models\User;
use App\Services\Deck;
use App\Services\HandoverReport;
use App\Support\DeckPdf;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class DeckTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function team(int $number): Team
    {
        return Event::current()->teams()->where('number', $number)->firstOrFail();
    }

    private function joinTeam(Team $team, int $nth = 0): Registration
    {
        $teen = $team->teens()->orderBy('code')->get()[$nth];
        $teen->forceFill(['status' => 'checked_in'])->issuePass();
        $teen->save();
        $this->post("/pass/{$teen->qr_token}/join")->assertRedirect('/team');

        return $teen;
    }

    /** Runs the clock to the end, so every step is unlocked. */
    private function unlockAll(): void
    {
        $event = Event::current();
        $live = LiveState::for($event);
        $n = count($event->phases());
        $live->apply('start', $n);
        foreach (range(1, $n) as $_) {
            $live->apply('next', $n);
        }
    }

    private function save(string $step, string $field, ?string $value, int $version = 0)
    {
        return $this->postJson('/team/deck', compact('step', 'field', 'value', 'version'));
    }

    public function test_every_stream_has_a_complete_seven_step_template(): void
    {
        $unlocks = collect(config('event.run_of_show'))->pluck('unlocks')->flatten()->all();
        foreach (['shape'] as $stream) {
            $tpl = Deck::template($stream);
            $this->assertCount(7, $tpl['steps']);
            foreach ($tpl['steps'] as $step) {
                foreach (['key', 'slide', 'title', 'prompt', 'hint', 'minutes', 'fields'] as $k) {
                    $this->assertNotEmpty($step[$k], "$stream.{$step['key']} needs $k");
                }
                $this->assertContains($step['key'], $unlocks, "The run of show never unlocks $stream.{$step['key']}.");
            }
        }
        foreach (Deck::icons() as $icon) {
            $this->assertFileExists(resource_path("icons/$icon.svg"), 'Run: node scripts/export-deck-icons.mjs');
        }
    }

    public function test_a_step_opens_only_when_its_phase_starts(): void
    {
        $team = $this->team(4);
        $this->joinTeam($team);
        $this->save('rule', 'rule', 'Our rule')->assertStatus(423);

        $event = Event::current();
        $live = LiveState::for($event);
        $n = count($event->phases());
        $live->apply('start', $n);
        $live->apply('next', $n);
        $live->apply('next', $n); // "Ideas sprint" unlocks team and rule
        $this->save('team', 'name', 'The Fixers')->assertOk();
        $this->save('rule', 'rule', 'Our rule')->assertStatus(423);
    }

    public function test_a_team_that_fills_every_step_gets_a_seven_slide_deck_with_no_design_choices(): void
    {
        $team = $this->team(4);
        DeckAnswer::where('team_id', $team->id)->delete();
        $this->joinTeam($team);
        $this->unlockAll();

        foreach (Deck::template($team->stream)['steps'] as $step) {
            foreach ($step['fields'] as $f) {
                $value = match ($f['kind']) {
                    'choice', 'clause' => $f['options'][0],
                    'app' => json_encode(['name' => 'SafeApp', 'feature' => 'Ask First']),
                    'screen' => json_encode(['blocks' => [['type' => 'text', 'text' => "Answer for {$f['label']}"]]]),
                    default => "Answer for {$f['label']}",
                };
                $this->save($step['key'], $f['key'], $value)->assertOk();
            }
        }
        $deck = Deck::full($team->fresh());
        $this->assertSame(7, $deck['done']);
        $this->assertSame(7, $deck['steps']);
        $this->assertSame($deck['title'], Deck::template($team->stream)['steps'][0]['fields'][0]['options'][0]);

        // Only words, fixed choices and an icon from the set: no colours, fonts or images.
        // The team may make up a name (DECISIONS 107), but only plain words: no links or markup.
        $this->save('team', 'name', 'https://example.org/face.jpg')->assertStatus(422);
        $this->save('rule', '_icon', 'https://example.org/face.jpg')->assertStatus(422);
        $this->save('rule', 'colour', '#ff0000')->assertStatus(422);
        $this->save('rule', '_icon', 'rocket')->assertOk();
        $allowed = collect(Deck::template($team->stream)['steps'])->pluck('fields')->flatten(1)->pluck('key')->push('_icon')->all();
        $this->assertEmpty(array_diff(DeckAnswer::where('team_id', $team->id)->pluck('field')->unique()->all(), $allowed));

        // Word limits are soft: saved, and the count is there for judges.
        $long = implode(' ', array_fill(0, 50, 'word'));
        $state = $this->save('rule', 'rule', $long, 1)->assertOk()->json();
        $this->assertSame(50, $state['deck']['rule']['rule']['words']);
        $this->save('rule', 'rule', str_repeat('x', 601), 2)->assertStatus(422);
    }

    public function test_deck_answers_use_the_same_conflict_check_as_ratings(): void
    {
        $team = $this->team(4);
        DeckAnswer::where('team_id', $team->id)->delete();
        $this->unlockAll();
        $this->joinTeam($team, 0);
        $this->save('rule', 'rule', 'From A')->assertOk();
        $this->joinTeam($team, 1);
        $res = $this->save('rule', 'rule', 'From B', 0)->assertStatus(409);
        $this->assertSame('From A', $res->json('conflict.value'));
        $this->save('rule', 'rule', 'From B', 1)->assertOk();
        $this->assertSame('From B', DeckAnswer::where('team_id', $team->id)->where('step', 'rule')->value('value'));
    }

    public function test_a_team_cannot_write_into_another_teams_deck(): void
    {
        $this->unlockAll();
        $this->joinTeam($this->team(4));
        $this->save('rule', 'rule', 'Ours')->assertOk();
        $this->assertSame(0, DeckAnswer::where('team_id', $this->team(5)->id)->count());
        $this->assertSame(1, DeckAnswer::where('team_id', $this->team(4)->id)->count());
    }

    public function test_present_mode_and_pdfs_are_for_organisers_only(): void
    {
        $team = $this->team(1);
        $urls = ["/present/{$team->id}", "/admin/teams/{$team->id}/deck.pdf", '/admin/decks.pdf'];
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        foreach ($urls as $url) {
            $this->actingAs(User::where('role', 'judge')->first())->get($url)->assertForbidden();
            $this->actingAs(User::where('role', 'mentor')->first())->get($url)->assertForbidden();
        }
        $org = User::where('role', 'organiser')->first();
        $this->actingAs($org)->get("/present/{$team->id}")->assertOk()
            ->assertInertia(fn ($p) => $p->component('Present/Show')->where('deck.title', 'The Rule Rewriters')->where('deck.steps', 7)
                ->where('next', $this->team(2)->id)->where('prev', null));
        $pdf = $this->actingAs($org)->get("/admin/teams/{$team->id}/deck.pdf")->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->actingAs($org)->get('/admin/decks.pdf')->assertOk();
    }

    public function test_the_pdf_has_one_page_per_slide(): void
    {
        $teams = Event::current()->teams()->orderBy('number')->take(2)->get();
        $pdf = DeckPdf::output($teams);
        $this->assertSame(14, preg_match_all('/\/Type\s*\/Page[^s]/', $pdf));
    }

    public function test_the_lawyers_hub_export_includes_the_decks_without_names(): void
    {
        $path = (new HandoverReport)->zip();
        $zip = new ZipArchive;
        $zip->open($path);
        $this->assertNotFalse($zip->locateName('pitch-decks.pdf'));
        $csv = $zip->getFromName('pitch-decks.csv');
        $this->assertStringContainsString('The Rule Rewriters', $csv);
        foreach (Registration::where('role', 'teen')->get() as $teen) {
            $this->assertStringNotContainsString((string) $teen->first_name, $csv);
        }
        $zip->close();
        @unlink($path);
    }

    public function test_the_purge_keeps_decks_but_not_who_wrote_them(): void
    {
        $this->unlockAll();
        $this->joinTeam($this->team(4));
        $this->save('rule', 'rule', 'Keep me')->assertOk();
        $this->artisan('genalpha:purge-personal-data', ['--force' => true])->assertSuccessful();
        $answer = DeckAnswer::where('value', 'Keep me')->first();
        $this->assertNotNull($answer);
        $this->assertNull($answer->registration_id);
    }
}
