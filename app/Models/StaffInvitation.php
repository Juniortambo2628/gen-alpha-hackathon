<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A role offered to somebody whose login belongs to another organisation (DECISIONS 134). They hold no role here, and
 * nobody here sees their name, until they accept. The row goes when they answer, or when it runs out.
 */
class StaffInvitation extends Model
{
    use MassPrunable;

    public const DAYS = 7;

    protected $fillable = ['event_id', 'user_id', 'invited_by', 'role', 'token_hash', 'expires_at'];

    protected $casts = ['expires_at' => 'datetime'];

    protected $hidden = ['token_hash'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public static function open(string $token): ?self
    {
        return static::query()->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())->first();
    }

    public function prunable(): Builder
    {
        return static::query()->where('expires_at', '<=', now());
    }
}
