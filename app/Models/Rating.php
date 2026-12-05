<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Rating extends Model
{
    public const COLOURS = ['green' => 'Green', 'amber' => 'Amber', 'red' => 'Red'];

    protected $fillable = ['team_id', 'clause', 'colour', 'reason', 'user_id', 'version', 'registration_id', 'confirmed_at', 'confirmed_by'];

    protected $casts = ['version' => 'integer', 'confirmed_at' => 'datetime'];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
