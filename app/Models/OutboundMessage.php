<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OutboundMessage extends Model
{
    protected $fillable = ['driver', 'to', 'body', 'status', 'purpose', 'registration_id', 'provider_response'];

    protected $hidden = ['to', 'body'];

    protected $casts = ['to' => 'encrypted', 'body' => 'encrypted'];
}
