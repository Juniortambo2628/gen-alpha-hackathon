<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEvent;
use Illuminate\Database\Eloquent\Model;

class OutboundMessage extends Model
{
    use BelongsToEvent;

    protected $fillable = ['event_id', 'driver', 'to', 'body', 'status', 'purpose', 'registration_id', 'provider_response'];

    protected $hidden = ['to', 'body'];

    protected $casts = ['to' => 'encrypted', 'body' => 'encrypted'];
}
