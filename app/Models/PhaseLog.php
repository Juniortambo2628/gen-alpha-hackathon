<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEvent;

use Illuminate\Database\Eloquent\Model;

class PhaseLog extends Model
{
    use BelongsToEvent;

    protected $fillable = ['event_id', 'phase_key', 'started_at', 'ended_at'];

    protected $casts = ['started_at' => 'datetime', 'ended_at' => 'datetime'];
}
