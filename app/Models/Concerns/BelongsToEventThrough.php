<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * A record that reaches its event through a parent (ROADMAP-V5 B1, DECISIONS 119): a rating through its team, a
 * guardian through the registration. Queries see only records whose parent is in the current event; the parent's
 * own scope does the work, so the chain holds however deep it goes.
 *
 * The model says which column and which parent: `protected static array $eventThrough = ['team_id', Team::class];`
 */
trait BelongsToEventThrough
{
    public static function bootBelongsToEventThrough(): void
    {
        static::addGlobalScope('event', function (Builder $query) {
            [$column, $parent] = static::$eventThrough;
            $query->whereIn($query->qualifyColumn($column), $parent::query()->select((new $parent)->getQualifiedKeyName()));
        });
    }

    public static function anyEvent(): Builder
    {
        return static::withoutGlobalScope('event');
    }
}
