<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEventThrough;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IdeaCard extends Model
{
    use BelongsToEventThrough;
    protected static array $eventThrough = ['team_id', Team::class];

    protected $fillable = ['team_id', 'registration_id', 'step', 'text', 'flags'];

    protected $casts = ['flags' => 'array'];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(Registration::class, 'registration_id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(CardVote::class);
    }
}
