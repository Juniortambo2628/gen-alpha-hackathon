<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PeoplesChoiceVote extends Model
{
    protected $fillable = ['event_id', 'team_id', 'voter'];
}
