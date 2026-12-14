<?php

namespace Tests\Feature;

use App\Models\DeckAnswer;
use App\Models\Event;
use App\Models\User;
use App\Services\Deck;
use App\Services\RunOfShow;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The event builder, stage 3 (ROADMAP-V5 B3, DECISIONS 128): each event's deck steps, the prototype switch and links. */
class DeliverablesTest extends TestCase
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

    /** The steps as the page sends them back, untouched. */
    private function form(array $steps): array
    {
        return array_map(fn ($s) => [
            'key' => $s['key'],
            'title' => $s['title'],
            'prompt' => $s['prompt'],
            'hint' => $s['hint'] ?? '',
            'example' => $s['example'] ?? '',
            'bonus' => $s['bonus'] ?? '',
            'minutes' => $s['minutes'],
            'fields' => array_map(fn ($f) => array_filter([
                'key' => $f['key'],
                'label' => $f['label'],
                'kind' => $f['kind'] ?? 'text',
                'words' => $f['words'] ?? null,
                'optional' => ! empty($f['optional']),
                'options' => ($f['kind'] ?? 'text') === 'choice' ? $f['options'] : null,
            ], fn ($v) => $v !== null), $s['fields']),
        ], $steps);
    }

    private function save(array $steps, bool $prototype = true)
    {
        return $this->actingAs($this->organiser())->post('/admin/event/deliverables', ['prototype' => $prototype, 'decks' => ['shape' => ['steps' => $steps]]]);
    }

    private function fresh(): Event
    {
        Event::forgetCurrent();
        $event = Event::findOrFail($this->event->id);
        Event::use($event);

        return $event;
    }

    private function standard(): array
    {
        return $this->form(config('decks.shape.steps'));
    }

    private function noAnswersOn(string ...$steps): void
    {
        DeckAnswer::query()->whereIn('step', $steps)->delete();
    }

    public function test_genalpha_reads_as_before_and_saving_the_page_unchanged_stores_nothing(): void
    {
        $this->assertSame(config('decks.shape.steps'), $this->event->deckSteps('shape'));
        $this->assertSame(array_column(config('decks.shape.steps'), 'key'), array_column(Deck::template('shape')['steps'], 'key'));
        $phaseKeys = array_values(array_unique(array_merge(...array_column(config('event.run_of_show'), 'unlocks'))));
        $can = array_column($this->event->unlockables(), 'key');
        sort($phaseKeys);
        sort($can);
        $this->assertSame($phaseKeys, $can, 'A phase can open what GenAlpha’s run of show opens, nothing more or less');

        $this->save($this->standard())->assertSessionHasNoErrors()->assertSessionHas('success', 'Deliverables saved.');
        $event = $this->fresh();
        $this->assertArrayNotHasKey('deliverables', $event->overrides ?? []);
        $this->assertArrayNotHasKey('run_of_show', $event->overrides ?? []);
        $this->assertSame(config('event.run_of_show'), $event->setting('run_of_show'));
    }

    public function test_the_page_shows_each_steps_boxes_answers_and_phase(): void
    {
        $this->actingAs($this->organiser())->get('/admin/event/deliverables')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Admin/Deliverables')
                ->where('prototype', true)
                ->where('prototypeStarted', 2)
                ->has('decks', 1)
                ->where('decks.0.key', 'shape')
                ->where('decks.0.changed', false)
                ->where('decks.0.steps.0.key', 'team')
                ->where('decks.0.steps.1.opensIn', 'Pick the problem')
                ->where('decks.0.steps.1.answers', 3)
                ->where('decks.0.steps.3.prototype', true)
                ->where('decks.0.steps.1.fields.0.kind', 'choice')
                ->has('decks.0.steps.1.fields.0.options', 8));
    }

    public function test_organisers_reword_steps_but_a_box_keeps_its_kind_and_a_step_its_slide(): void
    {
        $steps = $this->standard();
        $steps[1]['title'] = 'The harm we chose';
        $steps[1]['prompt'] = 'Which harm matters most at your school?';
        $steps[1]['example'] = '';
        $steps[1]['fields'][0]['options'] = ['Bullying in group chats', 'Scams'];
        $steps[1]['fields'][1]['label'] = 'A moment, and who it hurts';
        $steps[1]['fields'][1]['words'] = 50;
        $steps[1]['fields'][1]['kind'] = 'link'; // ignored: the box stays words

        $this->save($steps)->assertSessionHasNoErrors();
        $step = collect(Deck::template('shape')['steps'])->firstWhere('key', 'problem');
        $this->assertSame('The harm we chose', $step['title']);
        $this->assertSame('Which harm matters most at your school?', $step['prompt']);
        $this->assertNull($step['example']);
        $this->assertSame('quote', $step['slide']);
        $this->assertSame(['Bullying in group chats', 'Scams'], $step['fields'][0]['options']);
        $this->assertSame(['key' => 'story', 'label' => 'A moment, and who it hurts', 'words' => 50, 'kind' => 'text'], $step['fields'][1]);
        $this->assertTrue($this->fresh()->overrides['deliverables']['decks']['shape'] !== null);

        $this->expectException(ValidationException::class);
        Deck::clean($step['fields'][0], 'Fake pictures and AI tricks'); // a choice taken out is no longer one
    }

    public function test_a_step_of_their_own_asks_for_a_link_and_a_phase_can_open_it(): void
    {
        $steps = $this->standard();
        array_splice($steps, 6, 0, [[
            'key' => 'video', 'title' => 'Our video', 'prompt' => 'Share a one-minute video of your idea.', 'hint' => '', 'example' => '', 'bonus' => '', 'minutes' => 10,
            'fields' => [['key' => 'url', 'label' => 'Link to the video', 'kind' => 'link'], ['key' => 'about', 'label' => 'What it shows', 'kind' => 'text', 'words' => 20, 'optional' => true]],
        ]]);
        $this->save($steps)->assertSessionHasNoErrors();

        $step = collect(Deck::template('shape')['steps'])->firstWhere('key', 'video');
        $this->assertSame('pair', $step['slide']);
        $this->assertSame(['key' => 'url', 'kind' => 'link', 'label' => 'Link to the video'], array_intersect_key($step['fields'][0], array_flip(['key', 'kind', 'label'])));
        $this->assertTrue($step['fields'][1]['optional']);
        $this->assertContains('video', array_column($this->fresh()->unlockables(), 'key'));
        $this->assertSame('video', Deck::template('shape')['steps'][6]['key'], 'Where the organisers put it');

        $this->assertSame('https://example.org/our-video', Deck::clean($step['fields'][0], ' https://example.org/our-video '));
        foreach (['javascript:alert(1)', 'example.org', 'https://a b.org', 'ftp://example.org/x'] as $bad) {
            try {
                Deck::clean($step['fields'][0], $bad);
                $this->fail("$bad should be refused");
            } catch (ValidationException $e) {
                $this->assertSame('Paste one web address, starting with https://.', $e->errors()['value'][0]);
            }
        }
        $this->assertTrue(Deck::stepDone($step, ['video' => ['url' => ['value' => 'https://example.org/v']]]), 'The optional box can stay empty');
    }

    public function test_a_step_of_their_own_has_up_to_three_boxes_of_words_or_links(): void
    {
        $new = ['key' => 'extra', 'title' => 'Extra', 'prompt' => 'Tell us more.', 'minutes' => 5];
        $box = fn ($k, $kind = 'text') => ['key' => $k, 'label' => ucfirst($k), 'kind' => $kind];
        $this->save([...$this->standard(), [...$new, 'fields' => [$box('a'), $box('b'), $box('c'), $box('d')]]])
            ->assertSessionHasErrors(['decks.shape.steps.7.fields' => 'A step of your own has up to 3 boxes.']);
        $this->save([...$this->standard(), [...$new, 'fields' => [$box('a', 'app')]]])
            ->assertSessionHasErrors(['decks.shape.steps.7.fields' => 'A box of your own takes words or a link.']);
        $this->save([...$this->standard(), [...$new, 'key' => 'rate', 'fields' => [$box('a')]]])->assertSessionHasErrors('decks.shape.steps.7.key');
        $this->save([...$this->standard(), [...$new, 'key' => 'line', 'fields' => [$box('a')]]])
            ->assertSessionHasErrors(['decks.shape.steps.7.key' => 'Two steps have the same short name.']);
        $this->assertArrayNotHasKey('deliverables', $this->fresh()->overrides ?? []);
    }

    public function test_a_step_teams_started_stays_and_a_removed_one_leaves_the_run_of_show(): void
    {
        $without = array_values(array_filter($this->standard(), fn ($s) => $s['key'] !== 'voice'));
        $this->save($without)->assertSessionHasErrors(['decks.shape.steps' => '2 teams have started “How children help shape it”, so it stays.']);
        $this->assertSame(config('decks.shape.steps'), $this->fresh()->deckSteps('shape'));

        $this->save(array_values(array_filter($this->standard(), fn ($s) => $s['key'] !== 'team')))
            ->assertSessionHasErrors(['decks.shape.steps' => 'The team step stays: its name is the deck’s title everywhere.']);

        $this->noAnswersOn('voice');
        $this->save($without)->assertSessionHasNoErrors()->assertSessionHas('success', 'Deliverables saved. The run of show no longer opens steps that are gone.');
        $event = $this->fresh();
        $this->assertNotContains('voice', array_column(Deck::template('shape')['steps'], 'key'));
        $voice = collect($event->phases())->firstWhere('key', 'voice');
        $this->assertSame(['impact'], $voice['unlocks'], 'The phase keeps opening what is left');
        $this->assertSame(['problem', 'rule', 'build', 'impact', 'line'], array_slice(RunOfShow::unlocked($event->phases(), 'finished', null), 2));
    }

    public function test_the_prototype_can_be_switched_off_until_a_team_starts_it(): void
    {
        $this->save($this->standard(), false)->assertSessionHasErrors(['prototype' => '2 teams have started the prototype, so it stays on.']);
        $this->assertTrue($this->fresh()->prototypeOn());

        $this->noAnswersOn('build');
        $this->save($this->standard(), false)->assertSessionHasNoErrors();
        $event = $this->fresh();
        $this->assertFalse($event->prototypeOn());
        $this->assertSame(['deliverables' => ['prototype' => false]], array_intersect_key($event->overrides, ['deliverables' => 1]));
        $this->assertNotContains('build', array_column(Deck::template('shape')['steps'], 'key'));
        $this->assertNotContains('build', array_column($event->unlockables(), 'key'));
        $this->assertSame([], collect($event->phases())->firstWhere('key', 'build')['unlocks']);
        $this->assertCount(7, $event->deckSteps('shape', true), 'The step waits, for when it comes back on');

        $this->save($this->standard(), true)->assertSessionHasNoErrors();
        $event = $this->fresh();
        $this->assertTrue($event->prototypeOn());
        $this->assertArrayNotHasKey('deliverables', $event->overrides);
        $this->assertContains('build', array_column(Deck::template('shape')['steps'], 'key'));
    }

    public function test_run_of_show_offers_the_events_own_steps(): void
    {
        $steps = $this->standard();
        $steps[] = ['key' => 'video', 'title' => 'Our video', 'prompt' => 'Share it.', 'minutes' => 5, 'fields' => [['key' => 'url', 'label' => 'Link', 'kind' => 'link']]];
        $this->save($steps)->assertSessionHasNoErrors();

        $this->actingAs($this->organiser())->get('/admin/settings')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('unlockables', fn ($u) => collect($u)->contains(['key' => 'video', 'label' => 'Step: Our video'])
                && collect($u)->contains(['key' => 'rate', 'label' => 'Rating the rules'])));
    }

    public function test_only_organisers_edit_and_only_this_events_decks(): void
    {
        $judge = User::withRole('judge')->firstOrFail();
        $this->actingAs($judge)->get('/admin/event/deliverables')->assertForbidden();
        $this->actingAs($judge)->post('/admin/event/deliverables', ['prototype' => true, 'decks' => ['shape' => ['steps' => $this->standard()]]])->assertForbidden();

        $this->actingAs($this->organiser())->post('/admin/event/deliverables', ['prototype' => true, 'decks' => ['protect' => ['steps' => $this->form(config('decks.protect.steps'))]]])
            ->assertSessionHasErrors(['decks' => 'This event has no protect steps.']);
    }
}
