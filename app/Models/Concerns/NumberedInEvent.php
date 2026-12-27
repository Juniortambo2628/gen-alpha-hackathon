<?php

namespace App\Models\Concerns;

use App\Models\Event;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A record with a code counted in its event: T-0001, F-0001 and so on (DECISIONS 141). It takes its number, and its
 * place under the plan's limit, while it holds its event's row, so two people registering at the same moment wait
 * for each other instead of getting the same number or the same last place.
 *
 * Leave `code` out when making one. The first of these made in a transaction must come before other reads in it:
 * MySQL answers a transaction's plain reads as things stood at its first one.
 */
trait NumberedInEvent
{
    /** The letter before the number. */
    abstract public function codePrefix(): string;

    protected function performInsert(Builder $query): bool
    {
        $this->event_id ??= Event::current()->id;

        return DB::transaction(function () use ($query) {
            Event::query()->whereKey($this->event_id)->lockForUpdate()->value('id');
            $this->code ??= $this->freeCode();

            return parent::performInsert($query);
        });
    }

    private function freeCode(): string
    {
        $prefix = $this->codePrefix();
        $mine = fn () => static::anyEvent()->where('event_id', $this->event_id);
        $last = $mine()->where('code', 'like', $prefix.'-%')->orderByDesc('id')->value('code');
        $n = $last ? (int) substr($last, strlen($prefix) + 1) : 0;
        do {
            $code = sprintf('%s-%04d', $prefix, ++$n);
        } while ($mine()->where('code', $code)->exists());

        return $code;
    }
}
