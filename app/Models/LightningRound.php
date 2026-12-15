<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEvent;

use Illuminate\Database\Eloquent\Model;

class LightningRound extends Model
{
    use BelongsToEvent;

    protected $fillable = ['event_id', 'prompt', 'starts_at', 'ends_at'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime'];

    public function promptText(): string
    {
        $event = Event::inHand($this->event_id) ?? Event::find($this->event_id);

        return ($event ? $event->lightningPrompts() : (array) config('workspace.lightning_prompts'))[$this->prompt] ?? $this->prompt;
    }

    public function isOpen(): bool
    {
        return now()->lt($this->ends_at);
    }
}
