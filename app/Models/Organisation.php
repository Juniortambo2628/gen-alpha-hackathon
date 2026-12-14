<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An organisation running hackathons on Hatua: a school, a network, an NGO (ROADMAP-V5 B1, DECISIONS 117). It owns
 * its events. For now one install serves one organisation, named in config/hatua.php.
 */
class Organisation extends Model
{
    protected $fillable = ['name', 'slug', 'brand', 'profile'];

    protected $casts = ['brand' => 'array', 'profile' => 'array'];

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /** The install's own organisation: made the first time it is needed. */
    public static function default(): self
    {
        return static::query()->firstOrCreate(
            ['slug' => config('hatua.organisation.slug')],
            ['name' => config('hatua.organisation.name')],
        );
    }
}
