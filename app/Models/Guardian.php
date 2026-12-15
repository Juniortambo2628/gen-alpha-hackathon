<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEventThrough;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Guardian extends Model
{
    use BelongsToEventThrough;
    protected static array $eventThrough = ['registration_id', Registration::class];

    public const PHOTO = ['no_photos' => 'No photos of my child', 'group_only' => 'Group photos only', 'ok' => 'Photos are fine'];

    protected $fillable = ['registration_id', 'name', 'phone', 'email', 'consent_status', 'consent_at', 'photo_preference', 'day0_booked', 'consent_wording'];

    protected $hidden = ['name', 'phone', 'email'];

    protected $casts = [
        'name' => 'encrypted',
        'phone' => 'encrypted',
        'email' => 'encrypted',
        'consent_at' => 'datetime',
        'day0_booked' => 'boolean',
    ];

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }

    public function tokens(): HasMany
    {
        return $this->hasMany(ConsentToken::class);
    }

    public function maskedPhone(): string
    {
        $p = (string) $this->phone;

        return strlen($p) > 6 ? substr($p, 0, 6).str_repeat('•', strlen($p) - 9).substr($p, -3) : $p;
    }
}
