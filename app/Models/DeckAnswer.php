<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeckAnswer extends Model
{
    protected $fillable = ['team_id', 'step', 'field', 'value', 'version', 'registration_id', 'user_id', 'flags'];

    protected $casts = ['version' => 'integer', 'flags' => 'array'];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
