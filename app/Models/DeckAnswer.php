<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeckAnswer extends Model
{
    protected $fillable = ['team_id', 'step', 'field', 'value', 'version', 'registration_id', 'user_id', 'flags', 'first_filled_at'];

    protected $casts = ['version' => 'integer', 'flags' => 'array', 'first_filled_at' => 'datetime'];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
