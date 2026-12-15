<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEventThrough;

use Illuminate\Database\Eloquent\Model;

class TeamNudge extends Model
{
    use BelongsToEventThrough;
    protected static array $eventThrough = ['team_id', Team::class];

    protected $fillable = ['team_id', 'nudge', 'user_id'];
}
