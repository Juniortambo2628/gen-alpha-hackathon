<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Remix extends Model
{
    protected $fillable = ['team_id', 'source_team_id', 'declaration_line_id', 'keep', 'add', 'flags', 'registration_id'];

    protected $casts = ['flags' => 'array'];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'source_team_id');
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(DeclarationLine::class, 'declaration_line_id');
    }
}
