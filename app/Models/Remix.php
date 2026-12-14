<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEventThrough;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Remix extends Model
{
    use BelongsToEventThrough;
    protected static array $eventThrough = ['team_id', Team::class];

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
