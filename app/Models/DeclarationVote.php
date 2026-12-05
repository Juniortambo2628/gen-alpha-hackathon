<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeclarationVote extends Model
{
    protected $fillable = ['declaration_line_id', 'voter'];
}
