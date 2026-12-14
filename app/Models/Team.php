<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEvent;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Team extends Model
{
    use BelongsToEvent;

    protected $fillable = ['event_id', 'number', 'stream', 'join_code', 'ideas_response', 'ideas_response_at', 'locked'];

    protected $casts = ['ideas_response_at' => 'datetime', 'shortlisted_at' => 'datetime', 'locked' => 'boolean'];

    /** No 0/O, 1/I/L: easy to read off a screen and type. */
    private const JOIN_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    // 'shape' is the one challenge every team takes (owner's request, 12 Dec); the two old streams stay for old data.
    public const STREAMS = ['shape' => 'Shape the law', 'protect' => 'Protect', 'participate' => 'Participate'];

    /** Teams on these challenges rate the Bill's clauses (the warm-up), where the event has clauses to rate. */
    public const RATES = ['shape', 'protect'];

    public function rates(): bool
    {
        $event = $this->ownEvent();
        if ($event && ! $event->setting('clauses')) {
            return false; // a template without GenAlpha's Bill (DECISIONS 130)
        }

        return in_array($event?->track($this->stream)['deck'] ?? $this->stream, self::RATES, true);
    }

    public function ownEvent(): ?Event
    {
        return Event::inHand($this->event_id) ?? $this->event;
    }

    /** The name of the team's track, for certificates and labels; streams from before tracks keep their old names. */
    public function trackLabel(): string
    {
        return $this->ownEvent()?->track($this->stream)['label'] ?? self::STREAMS[$this->stream] ?? ucfirst((string) $this->stream);
    }

    /** The group rep (DECISIONS 98): a teen the mentor picks, who can answer for teammates without a device. */
    public function rep(): BelongsTo
    {
        return $this->belongsTo(Registration::class, 'rep_registration_id');
    }

    /** A mentor's screen on this team; or the rep's own phone, or the team's main screen once a rep is picked, may answer for a teammate. */
    public function canAnswerForOthers(TeamDevice $device): bool
    {
        if ($device->team_id === $this->id && $device->user_id !== null) {
            return true; // a mentor's screen answers for the group (DECISIONS 99)
        }

        return $this->rep_registration_id !== null && $device->team_id === $this->id
            && ($device->registration_id === null || $device->registration_id === $this->rep_registration_id)
            && $this->teens()->whereKey($this->rep_registration_id)->exists(); // still a teen on this team
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    public function teens(): HasMany
    {
        return $this->members()->where('role', 'teen');
    }

    public function adults(): HasMany
    {
        return $this->members()->where('role', '!=', 'teen');
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DeclarationLine::class);
    }

    public function scores(): HasMany
    {
        return $this->hasMany(Score::class);
    }

    public function cards(): HasMany
    {
        return $this->hasMany(IdeaCard::class);
    }

    public function deckAnswers(): HasMany
    {
        return $this->hasMany(DeckAnswer::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(TeamDevice::class);
    }

    public function nudges(): HasMany
    {
        return $this->hasMany(TeamNudge::class);
    }

    /** The 6-character code the team's main screen joins with (made on first use). */
    public function joinCode(): string
    {
        if (! $this->join_code) {
            do {
                $code = '';
                for ($i = 0; $i < 6; $i++) {
                    $code .= self::JOIN_ALPHABET[random_int(0, strlen(self::JOIN_ALPHABET) - 1)];
                }
            } while (static::query()->where('join_code', $code)->exists());
            $this->forceFill(['join_code' => $code])->save();
        }

        return $this->join_code;
    }

    public static function normaliseJoinCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    public function label(): string
    {
        // One challenge for everyone: the team number says it all. With several tracks, the track says which.
        $tracks = $this->ownEvent()?->tracks() ?? [];
        if (count($tracks) === 1 && $tracks[0]['key'] === $this->stream) {
            return 'Team '.$this->number;
        }
        if ($this->stream === 'shape' && ! collect($tracks)->contains('key', 'shape')) {
            return 'Team '.$this->number;
        }

        return 'Team '.$this->number.' · '.$this->trackLabel();
    }

    /** Ideas this team built on (Phase F). Earns the Remix badge. */
    public function remixes(): HasMany
    {
        return $this->hasMany(Remix::class);
    }
}
