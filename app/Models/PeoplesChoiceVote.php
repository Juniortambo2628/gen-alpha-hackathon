<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEvent;

use Illuminate\Database\Eloquent\Model;

class PeoplesChoiceVote extends Model
{
    use BelongsToEvent;

    protected $fillable = ['event_id', 'team_id', 'voter'];
}
