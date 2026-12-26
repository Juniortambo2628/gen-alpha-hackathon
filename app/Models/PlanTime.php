<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Paid plan time that waits its turn (DECISIONS 134): a smaller plan paid for while a bigger one runs, or what is left
 * of a smaller plan when a bigger one starts. Kept as a length, so it starts whenever the time before it ends.
 */
class PlanTime extends Model
{
    protected $table = 'plan_queue';

    protected $fillable = ['organisation_id', 'position', 'plan', 'period', 'seconds'];

    protected $casts = ['position' => 'integer', 'seconds' => 'integer'];
}
