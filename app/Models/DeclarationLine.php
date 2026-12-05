<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeclarationLine extends Model
{
    protected $fillable = ['team_id', 'text', 'approved', 'user_id', 'approved_at', 'source'];

    protected $casts = ['approved' => 'boolean', 'approved_at' => 'datetime'];

    public function votes(): HasMany
    {
        return $this->hasMany(DeclarationVote::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
