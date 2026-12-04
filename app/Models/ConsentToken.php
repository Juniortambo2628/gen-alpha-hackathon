<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ConsentToken extends Model
{
    protected $fillable = ['guardian_id', 'token_hash', 'expires_at', 'used_at'];

    protected $casts = ['expires_at' => 'datetime', 'used_at' => 'datetime'];

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    /** Creates a single-use token and returns the plain value (only its hash is stored). */
    public static function issueFor(Guardian $guardian): string
    {
        $plain = Str::random(48);
        static::create([
            'guardian_id' => $guardian->id,
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addDays((int) config('genalpha.consent_link_days', 21)),
        ]);

        return $plain;
    }

    public static function findUsable(string $plain): ?self
    {
        return static::query()
            ->where('token_hash', hash('sha256', $plain))
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();
    }
}
