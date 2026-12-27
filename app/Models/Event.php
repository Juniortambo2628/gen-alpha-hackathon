<?php

namespace App\Models;

use App\Services\ConsentPaths;
use App\Services\Deck;
use App\Support\OrgProfile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Event extends Model
{
    protected $fillable = ['organisation_id', 'slug', 'name', 'settings', 'overrides', 'status', 'base'];

    protected $casts = ['settings' => 'array', 'overrides' => 'array', 'base' => 'array', 'purged_at' => 'datetime'];

    protected $hidden = ['wall_token'];

    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    private static ?Event $current = null;

    protected static function booted(): void
    {
        // Every event belongs to an organisation (DECISIONS 117): one made without saying which joins the install's own.
        // Older migrations make the first event before the organisations table exists; the migration that adds it
        // then moves that event in.
        static::creating(function (Event $event) {
            if ($event->organisation_id === null && Schema::hasTable('organisations')) {
                $event->organisation_id = Organisation::default()->id;
            }
            // Its own wall link (DECISIONS 134). WALL_TOKEN names the link of the install's own event, once.
            if ($event->wall_token === null && Schema::hasColumn('events', 'wall_token')) {
                $own = $event->slug === config('event.slug') ? (string) config('genalpha.wall_token') : '';
                $event->wall_token = $own !== '' && ! static::query()->where('wall_token', $own)->exists() ? $own : Str::random(32);
            }
        });
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /** The one event (workspace) this prototype runs. */
    /** Where a browser's chosen event is kept (DECISIONS 118). */
    public const SESSION_KEY = 'hatua.event';

    /**
     * The event this request is about: the one the browser chose through an /e/{slug} link or a pass, kept in its
     * session (set by the CurrentEvent middleware), or else the install's own (config('event.slug')).
     */
    public static function current(): self
    {
        if (static::$current && static::$current->exists) {
            return static::$current;
        }

        return static::$current = static::fallback();
    }

    /** The organisation whose own address this request came in on (DECISIONS 124), if any. */
    protected static ?Organisation $within = null;

    /** Serves this request inside one organisation: only its events can be opened, and its newest is the default. */
    public static function within(?Organisation $organisation): void
    {
        static::$within = $organisation;
    }

    public static function withinOrganisation(): ?Organisation
    {
        return static::$within;
    }

    /** Whether this event may be opened on this address: any, except on another organisation's own address. */
    public static function allowedHere(self $event): bool
    {
        return ! static::$within || $event->organisation_id === static::$within->id;
    }

    /** The install's own event: what a browser that chose nothing sees, and what commands use. */
    public static function fallback(): self
    {
        if (static::$within) {
            return static::$within->homeEvent() ?? abort(404);
        }

        return static::query()->where('slug', config('event.slug'))->first() ?? static::query()->orderBy('id')->firstOrFail();
    }

    /** Uses this event for the rest of this request. */
    public static function use(self $event): void
    {
        static::$current = $event;
    }

    /** Uses this event for the rest of this request, and remembers it for this browser. */
    public static function choose(self $event): void
    {
        // A pass or a link for another organisation's event does not open on this organisation's address.
        abort_unless(static::allowedHere($event), 404);
        static::use($event);
        if (app()->bound('request') && request()->hasSession()) {
            request()->session()->put(self::SESSION_KEY, $event->id);
        }
    }

    /** The event already in hand for this request when it has this id, so a list of teams does not load it again. */
    public static function inHand(?int $id): ?self
    {
        return static::$current && static::$current->id === $id ? static::$current : null;
    }

    public static function forgetCurrent(): void
    {
        static::$current = null;
        static::$within = null;
    }

    /** Repo defaults (config/event.php) with the organisers' overrides on top. */
    public static function mergeSettings(array $defaults, ?array $overrides): array
    {
        // Maps merge key by key; lists (such as the run of show) are replaced whole, so removing an item sticks.
        foreach ($overrides ?? [] as $key => $value) {
            $defaults[$key] = is_array($value) && ! array_is_list($value) && is_array($defaults[$key] ?? null) && ! array_is_list($defaults[$key])
                ? self::mergeSettings($defaults[$key], $value)
                : $value;
        }
        // Criteria an organiser set on Judging and teams (DECISIONS 129) are a whole list, so a removed one stays removed;
        // everything reads them keyed, as config/event.php writes them.
        foreach (self::CRITERIA_LISTS as $key) {
            if (is_array($defaults[$key] ?? null) && $defaults[$key] !== [] && array_is_list($defaults[$key])) {
                $defaults[$key] = collect($defaults[$key])->keyBy('key')->map(fn ($c) => Arr::except($c, 'key'))->all();
            }
        }

        return $defaults;
    }

    /** The settings kept as a list of `{key, …}` when organisers set them, and read as a keyed map. */
    public const CRITERIA_LISTS = ['criteria', 'pitch_criteria'];

    /** Whether the room votes for a People's Choice winner (DECISIONS 129). On unless the organisers switch it off. */
    public function peoplesChoiceOn(): bool
    {
        return (bool) $this->setting('peoples_choice', true);
    }

    /** Saves the organisers' overrides and refreshes the merged settings. */
    public function applyOverrides(array $overrides): void
    {
        $this->overrides = $overrides ?: null;
        $this->settings = self::mergeSettings($this->baseSettings(), $overrides);
        $this->save();
    }

    /** What Event settings changes go on top of: the event's own base (B3), or config/event.php for GenAlpha's. */
    public function baseSettings(): array
    {
        return $this->base ?? config('event');
    }

    /** Whether the public sign-up forms are closed: after the event's day, or `registration_closes` when it is set. */
    public function registrationClosed(): bool
    {
        $last = $this->setting('registration_closes') ?: $this->setting('date');

        return $last && now()->gt(Carbon::parse($last)->endOfDay());
    }

    /** Whether the event's day is past. */
    public function isOver(): bool
    {
        return ($this->setting('date') ?? '9999-12-31') < now()->toDateString();
    }

    public function wallUrl(): string
    {
        return route('wall.show', $this->wall_token);
    }

    /** A new wall link; the old one stops at once. */
    public function renewWallLink(): void
    {
        $this->forceFill(['wall_token' => Str::random(32)])->save();
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    /** Whether this browser may open the event: a published one, anyone; a draft, its organisation's staff only. */
    public function openableBy(?User $user): bool
    {
        return ! $this->isDraft() || ($user && $user->roleIn($this) !== null);
    }

    /** The decks a track can use (config/decks.php): each brings its own steps. */
    public const DECKS = ['shape', 'protect', 'participate'];

    /**
     * The event's tracks (B3 stage 2): what teams work on, each with its own label and question on one of the decks.
     * With none set, one track comes from the single challenge, so GenAlpha reads as it always has.
     */
    public function tracks(): array
    {
        $set = $this->setting('tracks');
        if (is_array($set) && $set !== []) {
            return array_values(array_map(fn ($t) => [
                'key' => (string) $t['key'],
                'label' => (string) $t['label'],
                'question' => (string) ($t['question'] ?? ''),
                'deck' => in_array($t['deck'] ?? null, self::DECKS, true) ? $t['deck'] : 'shape',
                'own' => true,
            ], $set));
        }

        return [self::defaultTrack($this->setting('challenge', 'shape'))];
    }

    /** The one track an event has before organisers set any: the challenge, named as the streams always were. */
    public static function defaultTrack(string $challenge): array
    {
        return [
            'key' => $challenge,
            'label' => Team::STREAMS[$challenge] ?? (string) config("decks.$challenge.label", ucfirst($challenge)),
            'question' => (string) config("decks.$challenge.question", ''),
            'deck' => in_array($challenge, self::DECKS, true) ? $challenge : 'shape',
            'own' => false,
        ];
    }

    public function track(?string $key): ?array
    {
        return collect($this->tracks())->firstWhere('key', $key);
    }

    /** The track for a new team, taking turns by team number so tracks fill evenly. */
    public function trackFor(int $number): string
    {
        $tracks = $this->tracks();

        return $tracks[max(0, $number - 1) % count($tracks)]['key'];
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->settings ?? [], $key, $default);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    public function liveState(): HasOne
    {
        return $this->hasOne(LiveState::class);
    }

    /**
     * The deliverables (B3 stage 3, DECISIONS 128): whether teams build a prototype. Off, the steps with prototype
     * boxes leave every deck, and their answers wait unseen in case it comes back on.
     */
    /** The lightning bonus prompts: the event's own (a template sets them, DECISIONS 130), else config/workspace.php's. */
    public function lightningPrompts(): array
    {
        $own = $this->setting('lightning_prompts');

        return is_array($own) && $own !== [] ? $own : (array) config('workspace.lightning_prompts', []);
    }

    public function prototypeOn(): bool
    {
        return (bool) $this->setting('deliverables.prototype', true);
    }

    /** A deck's steps for this event: the organisers' own list where they made one, otherwise config/decks.php. */
    public function deckSteps(string $deck, bool $withPrototype = false): array
    {
        $own = $this->setting("deliverables.decks.$deck");
        $steps = is_array($own) && $own !== [] ? $own : (array) config("decks.$deck.steps", []);
        if (! $withPrototype && ! $this->prototypeOn()) {
            $steps = array_filter($steps, fn ($s) => ! self::isPrototypeStep($s));
        }

        return array_values($steps);
    }

    public static function isPrototypeStep(array $step): bool
    {
        return collect($step['fields'] ?? [])->contains(fn ($f) => in_array($f['kind'] ?? 'text', Deck::JSON_KINDS, true));
    }

    /** The decks this event's tracks use, each once, in track order. */
    public function usedDecks(): array
    {
        return array_values(array_unique(array_column($this->tracks(), 'deck')));
    }

    /**
     * What a run-of-show phase can open: the clause rating where a deck rates and the event has clauses, then every step of the event's own
     * decks. Worked out from the event, so a step the organisers add can be opened and a removed one cannot.
     *
     * @return list<array{key: string, label: string}>
     */
    public function unlockables(): array
    {
        $decks = $this->usedDecks();
        $out = array_intersect($decks, Team::RATES) && $this->setting('clauses') ? ['rate' => 'Rating the rules'] : [];
        foreach ($decks as $deck) {
            foreach ($this->deckSteps($deck) as $step) {
                $out[$step['key']] ??= 'Step: '.$step['title'];
            }
        }

        return array_map(fn ($k, $l) => ['key' => (string) $k, 'label' => $l], array_keys($out), $out);
    }

    /** The run-of-show phases, always as a clean list. */
    public function phases(): array
    {
        return array_values(array_map(fn ($p) => [
            'key' => (string) ($p['key'] ?? ''),
            'title' => (string) ($p['title'] ?? ''),
            'minutes' => max(1, (int) ($p['minutes'] ?? 1)),
            'unlocks' => array_values((array) ($p['unlocks'] ?? [])),
            'bonus' => (bool) ($p['bonus'] ?? false),
        ], $this->setting('run_of_show', [])));
    }

    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    /** A download's name: the event's own, "innovation-day-check-in-sheet.pdf" (DECISIONS 143). */
    public function fileName(string $what): string
    {
        return (OrgProfile::festival($this->organisation) ? 'tototechfest' : (Str::slug($this->name) ?: $this->slug)).'-'.$what;
    }

    /**
     * The ages on this event's teams, youngest and oldest (DECISIONS 144). Adults are not in it: they consent for
     * themselves, so the oldest is at most the year before adulthood.
     *
     * @return array{0: int, 1: int}
     */
    public function ages(): array
    {
        $oldest = max(5, ConsentPaths::ageOfMajority($this) - 1);
        $max = min($oldest, (int) ($this->setting('ages.max') ?: $oldest));

        return [min($max, max(5, (int) $this->setting('ages.min', 13))), $max];
    }

    /** The ages a family or a school may register: the teams' ages, and any younger children the event takes. */
    public function childAges(): array
    {
        [$min, $max] = $this->ages();
        // An event from before this setting takes families from 5, as it always has.
        $young = $this->setting('ages') === null ? 5 : $this->setting('ages.family_min');

        return [min($min, max(5, (int) ($young ?: $min))), $max];
    }

    /** Facts safe to show on public pages. */
    public function publicFacts(): array
    {
        return ['ages' => $this->ages(), 'child_ages' => $this->childAges()] + Arr::only($this->settings, [
            'name', 'festival', 'festival_long', 'date', 'date_label', 'venue', 'hall', 'start_time', 'end_time',
            'check_in_time', 'doors_open_time', 'toto_tank_time', 'grand_finale_time', 'day0_briefing_label',
            'feedback_date', 'data_deletion_date', 'ticket_note', 'ticket_url', 'contact_email', 'contact_phone',
            'counties', 'team_size',
        ]);
    }
}
