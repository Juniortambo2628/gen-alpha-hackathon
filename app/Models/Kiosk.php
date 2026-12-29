<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * A walk-in kiosk (ROADMAP-V5 A2, DECISIONS 116). An organiser makes one and opens its start link on a tablet; the
 * tablet then holds a key in a cookie and shows only the kiosk, for this event, until the organiser stops it or the
 * key runs out at the end of the day. No one signs in on it.
 */
class Kiosk extends Model
{
    use BelongsToEvent;

    public const COOKIE = 'kiosk';

    /** How long a start link works. */
    public const START_MINUTES = 15;

    /** How long a started kiosk keeps working: the event day. */
    public const KEY_HOURS = 18;

    protected $fillable = ['event_id', 'name', 'start_hash', 'start_expires_at', 'token_hash', 'started_at', 'last_seen_at', 'people', 'created_by', 'stopped_at'];

    protected $casts = [
        'start_expires_at' => 'datetime',
        'started_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'stopped_at' => 'datetime',
        'people' => 'integer',
    ];

    /** Makes a kiosk and returns it with its start token (shown once, as a link and a QR code). */
    public static function make(Event $event, string $name, ?int $by): array
    {
        $start = Str::random(40);
        $kiosk = static::create([
            'event_id' => $event->id,
            'name' => $name,
            'start_hash' => hash('sha256', $start),
            'start_expires_at' => now()->addMinutes(self::START_MINUTES),
            'created_by' => $by,
        ]);

        return [$kiosk, $start];
    }

    /** A new start link for the same kiosk, for a tablet that lost its key or a link that ran out. */
    public function newStart(): string
    {
        $start = Str::random(40);
        $this->update(['start_hash' => hash('sha256', $start), 'start_expires_at' => now()->addMinutes(self::START_MINUTES), 'stopped_at' => null]);

        return $start;
    }

    /** A start link still waiting to be used, in any event: the link itself says which (DECISIONS 118). */
    public static function findStart(string $token): ?self
    {
        return static::anyEvent()->where('start_hash', hash('sha256', $token))->where('start_expires_at', '>', now())
            ->whereNull('stopped_at')->first();
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** Uses a start link once: the device gets its own key, and the link stops working. */
    public static function start(string $token): ?array
    {
        $kiosk = static::findStart($token);
        if (! $kiosk) {
            return null;
        }
        $key = Str::random(48);
        $kiosk->update(['start_hash' => null, 'start_expires_at' => null, 'token_hash' => hash('sha256', $key), 'started_at' => now(), 'last_seen_at' => now()]);

        return [$kiosk, $key];
    }

    /** The running kiosk this request comes from, or null. */
    public static function fromRequest(Request $request): ?self
    {
        $key = (string) $request->cookie(self::COOKIE);
        if ($key === '') {
            return null;
        }
        $kiosk = static::query()->where('token_hash', hash('sha256', $key))->whereNull('stopped_at')
            ->where('event_id', Event::current()->id)->first();
        if (! $kiosk || ! $kiosk->started_at || $kiosk->started_at->lt(now()->subHours(self::KEY_HOURS))) {
            return null;
        }
        if (! $kiosk->last_seen_at || $kiosk->last_seen_at->lt(now()->subMinute())) {
            $kiosk->forceFill(['last_seen_at' => now()])->save();
        }

        return $kiosk;
    }

    public function status(): string
    {
        return match (true) {
            $this->stopped_at !== null => 'stopped',
            $this->started_at === null => 'waiting',
            $this->started_at->lt(now()->subHours(self::KEY_HOURS)) => 'expired',
            default => 'running',
        };
    }
}
