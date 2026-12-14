<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEventThrough;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ConsentToken extends Model
{
    use BelongsToEventThrough;
    protected static array $eventThrough = ['guardian_id', Guardian::class];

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

    /**
     * A parent's link, in any event: the link says which. Its event is used for the rest of the request, so the
     * guardian and the child it leads to are found (DECISIONS 119).
     */
    public static function findUsable(string $plain): ?self
    {
        $token = static::anyEvent()
            ->where('token_hash', hash('sha256', $plain))
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();
        $eventId = $token ? Registration::anyEvent()
            ->whereKey(Guardian::anyEvent()->whereKey($token->guardian_id)->value('registration_id'))->value('event_id') : null;
        if (! $eventId || ! ($event = Event::query()->find($eventId))) {
            return null;
        }
        Event::use($event);

        return $token;
    }
}
