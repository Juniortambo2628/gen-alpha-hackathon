<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeclarationLine extends Model
{
    protected $fillable = ['team_id', 'text', 'approved', 'user_id', 'approved_at'];

    protected $casts = ['approved' => 'boolean', 'approved_at' => 'datetime'];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
