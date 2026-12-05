<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CalibrationScore extends Model
{
    protected $fillable = ['event_id', 'user_id', 'criteria', 'total'];

    protected $casts = ['criteria' => 'array', 'total' => 'float'];

    public function judge(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
