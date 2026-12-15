<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEventThrough;

use Illuminate\Database\Eloquent\Model;

class DeclarationVote extends Model
{
    use BelongsToEventThrough;
    protected static array $eventThrough = ['declaration_line_id', DeclarationLine::class];

    protected $fillable = ['declaration_line_id', 'voter'];
}
