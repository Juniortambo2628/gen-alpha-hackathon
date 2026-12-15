<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEventThrough;

use Illuminate\Database\Eloquent\Model;

class CardVote extends Model
{
    use BelongsToEventThrough;
    protected static array $eventThrough = ['team_id', Team::class];

    protected $fillable = ['idea_card_id', 'team_id', 'voter'];
}
