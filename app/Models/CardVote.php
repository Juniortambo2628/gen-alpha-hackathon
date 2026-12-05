<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CardVote extends Model
{
    protected $fillable = ['idea_card_id', 'team_id', 'voter'];
}
