<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEventThrough;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BonusEntry extends Model
{
    use BelongsToEventThrough;
    protected static array $eventThrough = ['team_id', Team::class];

    protected $fillable = ['team_id', 'step', 'lightning_round_id', 'text', 'flags', 'registration_id', 'points', 'ticked_at', 'ticked_by'];

    protected $casts = ['flags' => 'array', 'ticked_at' => 'datetime', 'points' => 'integer'];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function lightning(): BelongsTo
    {
        return $this->belongsTo(LightningRound::class, 'lightning_round_id');
    }
}
