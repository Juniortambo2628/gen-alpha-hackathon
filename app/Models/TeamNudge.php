<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TeamNudge extends Model
{
    protected $fillable = ['team_id', 'nudge', 'user_id'];
}
