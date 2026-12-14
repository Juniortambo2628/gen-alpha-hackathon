<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEvent;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The shared run-of-show clock. Devices never trust their own clock: the server sends the seconds left,
 * and each device counts down from the moment it received them.
 */
class LiveState extends Model
{
    use BelongsToEvent;

    public const ACTIONS = ['start', 'pause', 'extend', 'next', 'back', 'reset'];

    public const EXTEND_SECONDS = 120;

    protected $fillable = ['event_id', 'phase_index', 'started_at', 'paused_at', 'extra_seconds', 'version', 'declaration_vote', 'peoples_choice', 'wall_scene', 'wall_team_id', 'pitch_started_at'];

    protected $attributes = ['extra_seconds' => 0, 'version' => 0, 'declaration_vote' => 'off', 'peoples_choice' => 'off', 'wall_scene' => 'auto'];

    protected $casts = [
        'phase_index' => 'integer',
        'started_at' => 'datetime',
        'paused_at' => 'datetime',
        'extra_seconds' => 'integer',
        'version' => 'integer',
        'wall_team_id' => 'integer',
        'pitch_started_at' => 'datetime',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public static function for(Event $event): self
    {
        return static::query()->firstOrCreate(['event_id' => $event->id]);
    }

    /** idle | running | paused | finished */
    public function status(int $phaseCount): string
    {
        if ($this->phase_index === null) {
            return 'idle';
        }
        if ($this->phase_index >= $phaseCount) {
            return 'finished';
        }

        return $this->paused_at ? 'paused' : 'running';
    }

    /** Seconds left in the current phase (negative once it runs over). */
    public function remaining(array $phase, ?CarbonInterface $now = null): int
    {
        $now ??= now();
        $duration = $phase['minutes'] * 60 + $this->extra_seconds;
        if (! $this->started_at) {
            return $duration;
        }
        $elapsed = (int) $this->started_at->diffInSeconds($this->paused_at ?? $now, true);

        return $duration - $elapsed;
    }

    /** Applies an organiser's control. Returns false when the action makes no sense right now. */
    public function apply(string $action, int $phaseCount): bool
    {
        $now = now();
        $status = $this->status($phaseCount);

        switch ($action) {
            case 'start':
                if ($status === 'idle' || $status === 'finished') {
                    $this->goTo(0, $now);
                } elseif ($status === 'paused') {
                    // Shift the start forward by the pause, so the time left is what it was when paused.
                    $this->started_at = $this->started_at->copy()->addSeconds((int) $this->paused_at->diffInSeconds($now, true));
                    $this->paused_at = null;
                } else {
                    return false;
                }
                break;
            case 'pause':
                if ($status !== 'running') {
                    return false;
                }
                $this->paused_at = $now;
                break;
            case 'extend':
                if (! in_array($status, ['running', 'paused'], true)) {
                    return false;
                }
                $this->extra_seconds += self::EXTEND_SECONDS;
                break;
            case 'next':
                if ($status === 'idle' || $status === 'finished') {
                    return false;
                }
                $this->goTo($this->phase_index + 1, $now);
                break;
            case 'back':
                if ($status === 'idle' || ($this->phase_index ?? 0) === 0) {
                    return false;
                }
                $this->goTo(min($this->phase_index, $phaseCount) - 1, $now);
                break;
            case 'reset':
                $this->phase_index = null;
                $this->started_at = null;
                $this->paused_at = null;
                $this->extra_seconds = 0;
                break;
            default:
                return false;
        }

        $this->version++;
        $this->save();
        $this->logPhase($action, $status);

        return true;
    }

    /** Records when phases really start and end (for the On the Clock badge). */
    private function logPhase(string $action, string $before): void
    {
        $moved = in_array($action, ['next', 'back', 'reset'], true) || ($action === 'start' && $before !== 'paused');
        if (! $moved) {
            return;
        }
        PhaseLog::query()->where('event_id', $this->event_id)->whereNull('ended_at')->update(['ended_at' => now()]);
        $phases = Event::query()->find($this->event_id)?->phases() ?? [];
        if ($this->phase_index !== null && isset($phases[$this->phase_index])) {
            PhaseLog::create(['event_id' => $this->event_id, 'phase_key' => $phases[$this->phase_index]['key'], 'started_at' => now()]);
        }
    }

    private function goTo(int $index, CarbonInterface $now): void
    {
        $this->phase_index = $index;
        $this->started_at = $now;
        $this->paused_at = null;
        $this->extra_seconds = 0;
    }
}
