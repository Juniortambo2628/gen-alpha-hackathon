<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEventThrough;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Score extends Model
{
    use BelongsToEventThrough;
    protected static array $eventThrough = ['team_id', Team::class];

    protected $fillable = ['team_id', 'user_id', 'round', 'criteria', 'total', 'comment'];

    protected $casts = ['criteria' => 'array', 'total' => 'float'];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function judge(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Weighted total out of 100. Each criterion is 1 to 5; weights come from the event settings.
     *
     * @param  array<string,int>  $scores
     * @param  array<string,array{label:string,weight:float|int}>  $criteria
     */
    public static function weightedTotal(array $scores, array $criteria): float
    {
        $weightSum = 0;
        $acc = 0;
        foreach ($criteria as $key => $c) {
            $w = (float) ($c['weight'] ?? 1);
            $weightSum += $w;
            $acc += $w * (((int) ($scores[$key] ?? 0)) / 5);
        }

        return $weightSum > 0 ? round($acc / $weightSum * 100, 1) : 0.0;
    }
}
