<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A school representative's consent for a list of their students (ROADMAP-V5 A1, DECISIONS 109). Each student it
 * covers is a confirmed registration with consent_basis "school". The representative's details are encrypted at
 * rest and only the Safeguarding Lead sees them.
 */
class ConsentGrant extends Model
{
    public const ROLES = [
        'teacher' => 'Teacher',
        'head' => 'Head teacher or principal',
        'patron' => 'Club patron',
        'other' => 'Other school staff',
    ];

    protected $fillable = [
        'event_id', 'code', 'source', 'school', 'rep_name', 'rep_role', 'rep_phone', 'rep_email', 'media_consent',
        'signed_name', 'signed_on', 'form_ref', 'entered_by',
    ];

    protected $hidden = ['school', 'rep_name', 'rep_phone', 'rep_email', 'signed_name'];

    protected $casts = [
        'school' => 'encrypted',
        'rep_name' => 'encrypted',
        'rep_phone' => 'encrypted',
        'rep_email' => 'encrypted',
        'signed_name' => 'encrypted',
        'signed_on' => 'date',
    ];

    public function students(): HasMany
    {
        return $this->hasMany(Registration::class)->orderBy('id');
    }

    public static function nextCode(int $eventId): string
    {
        $last = static::query()->where('event_id', $eventId)->orderByDesc('id')->value('code');
        $n = $last ? ((int) substr($last, 2)) + 1 : 1;
        do {
            $code = sprintf('S-%04d', $n++);
        } while (static::query()->where('code', $code)->exists());

        return $code;
    }
}
