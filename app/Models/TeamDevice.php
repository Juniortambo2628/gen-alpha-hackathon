<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** A browser joined to a team workspace. The raw token lives only in the browser's session. */
class TeamDevice extends Model
{
    protected $fillable = ['team_id', 'registration_id', 'token_hash', 'last_seen_at'];

    protected $casts = ['last_seen_at' => 'datetime'];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }

    /** @return array{0: self, 1: string} the device and its raw token */
    public static function issue(Team $team, ?Registration $registration): array
    {
        $token = Str::random(48);
        $device = static::create([
            'team_id' => $team->id,
            'registration_id' => $registration?->id,
            'token_hash' => hash('sha256', $token),
            'last_seen_at' => now(),
        ]);

        return [$device, $token];
    }

    public static function findByToken(?string $token): ?self
    {
        return $token ? static::query()->where('token_hash', hash('sha256', $token))->first() : null;
    }

    /** Who this device votes and edits as: the teen's code (or the teammate the rep answers for), or the main screen. */
    public function voterKey(?Registration $as = null): string
    {
        $id = $as?->id ?? $this->registration_id;

        return $id ? 'r:'.$id : 'd:'.$this->id;
    }

    public function displayCode(): string
    {
        return $this->registration?->code ?? 'Main screen';
    }
}
