<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Team extends Model
{
    protected $fillable = ['event_id', 'number', 'stream', 'join_code', 'ideas_response', 'ideas_response_at'];

    protected $casts = ['ideas_response_at' => 'datetime'];

    /** No 0/O, 1/I/L: easy to read off a screen and type. */
    private const JOIN_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const STREAMS = ['protect' => 'Protect', 'participate' => 'Participate'];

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
        return 'Team '.$this->number.' · '.(self::STREAMS[$this->stream] ?? ucfirst($this->stream));
    }

    /** Ideas this team built on (Phase F). Earns the Remix badge. */
    public function remixes(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Remix::class);
    }
}
