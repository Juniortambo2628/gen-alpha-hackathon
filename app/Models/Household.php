<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEvent;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One Toto Tech Festival family form (DECISIONS 103). Every name, phone and ID number is encrypted. */
class Household extends Model
{
    use BelongsToEvent;

    public const RELATIONSHIPS = ['mother' => 'Mother', 'father' => 'Father', 'legal_guardian' => 'Legal guardian', 'other' => 'Other'];

    public const TRACKS = ['5-8' => 'Ages 5 to 8', '9-12' => 'Ages 9 to 12', '13-17' => 'Ages 13 to 17'];

    public const MEDIA = ['opt_in' => 'Photos allowed (opt in)', 'opt_out' => 'No photos (opt out)'];

    protected $fillable = [
        'event_id', 'code', 'source', 'parent_first_name', 'parent_last_name', 'parent_phone', 'parent_email', 'relationship',
        'relationship_other', 'residence', 'mobilising_partner', 'emergency_name', 'emergency_phone', 'parent_accompanies',
        'companion_name', 'companion_phone', 'companion_relationship', 'companion_id_number', 'media_consent',
        'participation_ack', 'safeguarding_ack', 'privacy_ack', 'signed_name', 'signed_on', 'teen_assent',
        'mobilised_by', 'media_marker_issued', 'checkin_initials', 'entered_by',
    ];

    protected $hidden = [
        'parent_first_name', 'parent_last_name', 'parent_phone', 'parent_email', 'emergency_name', 'emergency_phone',
        'companion_name', 'companion_phone', 'companion_id_number', 'signed_name',
    ];

    protected $casts = [
        'parent_first_name' => 'encrypted',
        'parent_last_name' => 'encrypted',
        'parent_phone' => 'encrypted',
        'parent_email' => 'encrypted',
        'emergency_name' => 'encrypted',
        'emergency_phone' => 'encrypted',
        'companion_name' => 'encrypted',
        'companion_phone' => 'encrypted',
        'companion_id_number' => 'encrypted',
        'signed_name' => 'encrypted',
        'signed_on' => 'date',
        'parent_accompanies' => 'boolean',
        'participation_ack' => 'boolean',
        'safeguarding_ack' => 'boolean',
        'privacy_ack' => 'boolean',
        'teen_assent' => 'boolean',
        'media_marker_issued' => 'boolean',
    ];

    public function children(): HasMany
    {
        return $this->hasMany(Registration::class)->orderBy('id');
    }

    public static function nextCode(int $eventId): string
    {
        $last = static::anyEvent()->where('event_id', $eventId)->orderByDesc('id')->value('code');
        $n = $last ? ((int) substr($last, 2)) + 1 : 1;
        do {
            $code = sprintf('F-%04d', $n++);
        } while (static::anyEvent()->where('code', $code)->exists()); // codes are unique across the install

        return $code;
    }

    public static function trackFor(int $age): string
    {
        return $age <= 8 ? '5-8' : ($age <= 12 ? '9-12' : '13-17');
    }

    public function parentName(): string
    {
        return trim($this->parent_first_name.' '.$this->parent_last_name);
    }
}
