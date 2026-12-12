<?php

namespace Tests\Feature;

use App\Models\DeckAnswer;
use App\Models\Event;
use App\Models\LiveState;
use App\Models\Team;
use App\Services\Deck;
use App\Services\HandoverReport;
use App\Support\DeckPdf;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** DECISIONS 93: the prototype builder: an app, up to three screens of blocks, and a different user per team. */
class PrototypeTest extends TestCase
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

    private function joinAndUnlock(Team $team): void
    {
        $teen = $team->teens()->orderBy('code')->first();
        $teen->forceFill(['status' => 'checked_in'])->issuePass();
        $teen->save();
        $this->post("/pass/{$teen->qr_token}/join")->assertRedirect('/team');
        $event = Event::current();
        $live = LiveState::for($event);
        $n = count($event->phases());
        $live->apply('start', $n);
        foreach (range(1, $n) as $_) {
            $live->apply('next', $n);
        }
    }

    private function save(string $field, array|string $value, int $version = 0)
    {
        return $this->postJson('/team/deck', ['step' => 'build', 'field' => $field, 'value' => is_array($value) ? json_encode($value) : $value, 'version' => $version]);
    }

    public function test_a_team_builds_an_app_that_counts_as_done_with_two_screens(): void
    {
        $team = $this->team(4);
        DeckAnswer::where('team_id', $team->id)->delete();
        $this->joinAndUnlock($team);
        $step = collect(Deck::template('shape')['steps'])->firstWhere('key', 'build');

        $this->save('app', ['name' => 'KidShield', 'feature' => 'Ask First', 'type' => 'A game', 'theme' => 'violet', 'logo' => 'shield'])->assertOk();
        $this->save('screen1', ['title' => 'Chat', 'blocks' => [
            ['type' => 'message', 'from' => 'Player 1', 'text' => 'Hi!'],
            ['type' => 'button', 'text' => 'Open', 'to' => 2],
        ]])->assertOk();
        $this->assertFalse(Deck::stepDone($step, Deck::answers($team)), 'One screen is not enough');

        $this->save('screen2', ['blocks' => [['type' => 'toggle', 'text' => 'Tell my adult', 'on' => true]]])->assertOk();
        $this->assertTrue(Deck::stepDone($step, Deck::answers($team)), 'Screen 3 is optional');

        $app = json_decode(Deck::answers($team)['build']['app']['value'], true);
        $this->assertSame(['name' => 'KidShield', 'feature' => 'Ask First', 'type' => 'A game', 'theme' => 'violet', 'logo' => 'shield'], $app);
    }

    public function test_the_server_keeps_only_what_the_builder_can_draw(): void
    {
        $clean = fn (array $v) => json_decode(Deck::cleanPrototype('screen', json_encode($v)), true);

        $out = $clean(['title' => str_repeat('T', 50), 'script' => '<b>x</b>', 'blocks' => [
            ['type' => 'button', 'text' => 'Go', 'to' => 9, 'onclick' => 'alert(1)', 'style' => 'neon'],
            ['type' => 'picture', 'icon' => 'https://example.org/face.jpg', 'text' => 'Me'],
            ['type' => 'choice', 'text' => 'Pick', 'options' => ['a', '', 'b', 'c', 'd']],
            ['type' => 'timer', 'minutes' => 500],
        ]]);
        $this->assertSame(30, mb_strlen($out['title']));
        $this->assertArrayNotHasKey('script', $out);
        $this->assertSame(['text' => 'Go', 'style' => 'main', 'to' => 3, 'type' => 'button'], $out['blocks'][0], 'Links stay within the three screens');
        $this->assertSame('smartphone', $out['blocks'][1]['icon'], 'Pictures are icons from the set, never a link or upload');
        $this->assertSame(['a', 'b'], $out['blocks'][2]['options']);
        $this->assertSame(60, $out['blocks'][3]['minutes']);

        $tooMany = $clean(['blocks' => array_fill(0, 12, ['type' => 'text', 'text' => 'x'])]);
        $this->assertCount(config('decks.prototype.max_blocks'), $tooMany['blocks']);

        $this->expectException(ValidationException::class);
        Deck::cleanPrototype('screen', json_encode(['blocks' => [['type' => 'video', 'src' => 'x']]]));
    }

    public function test_broken_or_foreign_values_are_refused(): void
    {
        $this->joinAndUnlock($this->team(4));
        $this->save('screen1', 'not json')->assertStatus(422);
        $this->save('screen1', ['blocks' => [['type' => 'iframe']]])->assertStatus(422);
        $this->save('app', ['theme' => 'neon-pink', 'logo' => 'skull'])->assertOk();
        $this->assertNull(Deck::answers($this->team(4))['build']['app']['value'] ?? null, 'Nothing valid was left to keep');
    }

    public function test_every_team_gets_a_different_user_to_design_for(): void
    {
        $personas = Event::current()->teams()->orderBy('number')->get()->map(fn ($t) => Deck::persona($t)['who']);
        $this->assertSame($personas->count(), $personas->unique()->count());
        $this->assertGreaterThanOrEqual(10, count(config('decks.personas')), 'Enough users for ten teams');

        $team = $this->team(1);
        $this->joinAndUnlock($team);
        $this->getJson('/team/state')->assertJsonPath('team.persona.who', Deck::persona($team)['who']);
    }

    public function test_the_word_filter_reads_inside_screens(): void
    {
        $this->joinAndUnlock($this->team(4));
        $this->save('screen1', ['blocks' => [['type' => 'message', 'from' => 'Me', 'text' => 'call me on 0712 345 678']]])->assertOk();
        $this->assertNotEmpty(DeckAnswer::where('field', 'screen1')->where('team_id', $this->team(4)->id)->value('flags'));
    }

    public function test_pdf_and_csv_show_the_app_in_words(): void
    {
        $team = $this->team(1); // a seeded sample with three screens
        $this->assertStringStartsWith('%PDF', DeckPdf::output(collect([$team])));
        $html = view('pdf.deck', ['decks' => [(fn () => self::prepare(Deck::full($team)))->call(new DeckPdf)], 'generatedAt' => 'now'])->render();
        $this->assertStringContainsString('PicGuard', $html);
        $this->assertStringContainsString('Take it down', $html);
        $this->assertStringContainsString(e(Deck::persona($team)['who']), $html);

        $csv = HandoverReport::decksCsv(collect([$team]));
        $this->assertStringContainsString('PicGuard (A social app), feature: [Sample] Fake Photo Alarm', $csv);
        $this->assertStringContainsString('[Button → screen 3] Take it down', $csv);
        $this->assertStringNotContainsString('"blocks"', $csv);
    }

    public function test_every_starter_screen_fits_the_builder_on_any_screen(): void
    {
        $starters = config('decks.prototype.starters');
        $this->assertGreaterThanOrEqual(6, count($starters));
        foreach ([1, 2, 3] as $n) {
            $this->assertNotEmpty(array_filter($starters, fn ($s) => $s['screen'] === $n), "A starter suits screen $n");
        }
        foreach ($starters as $s) {
            foreach ([1, 2, 3] as $n) {
                // The same 'next' and 'first' rule as fromStarter() in Prototype.jsx.
                $blocks = array_map(function ($b) use ($n) {
                    if ($b['type'] === 'button') {
                        $b['to'] = match ($b['to'] ?? null) {
                            'next' => $n < 3 ? $n + 1 : null,
                            'first' => $n > 1 ? 1 : null,
                            default => null,
                        };
                    }

                    return $b;
                }, $s['blocks']);
                $kept = json_decode(Deck::cleanPrototype('screen', json_encode(['title' => $s['title'], 'blocks' => $blocks])), true);
                $this->assertSame($s['title'], $kept['title'], "{$s['key']} title fits");
                $this->assertCount(count($blocks), $kept['blocks'], "{$s['key']} keeps every block");
                foreach ($blocks as $i => $b) {
                    foreach (['text', 'from', 'options', 'items'] as $k) {
                        if (isset($b[$k])) {
                            $this->assertSame($b[$k], $kept['blocks'][$i][$k], "{$s['key']} block $i $k is not cut short");
                        }
                    }
                    $this->assertNotSame($n, $b['to'] ?? null, "{$s['key']} never links screen $n to itself");
                }
            }
        }
    }
}
