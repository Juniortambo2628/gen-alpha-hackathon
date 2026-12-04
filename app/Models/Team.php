<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Team extends Model
{
    protected $fillable = ['event_id', 'number', 'stream'];

    public const STREAMS = ['protect' => 'Protect', 'participate' => 'Participate'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    public function teens(): HasMany
    {
        return $this->members()->where('role', 'teen');
    }

    public function adults(): HasMany
    {
        return $this->members()->where('role', '!=', 'teen');
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DeclarationLine::class);
    }

    public function scores(): HasMany
    {
        return $this->hasMany(Score::class);
    }

    public function label(): string
    {
        return 'Team '.$this->number.' · '.(self::STREAMS[$this->stream] ?? ucfirst($this->stream));
    }
}
