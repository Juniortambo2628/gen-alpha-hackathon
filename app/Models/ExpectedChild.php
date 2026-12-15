<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEvent;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A child on a school list or a partial paper form, expected at the Toto Tech Festival (DECISIONS 105). Not a
 * registration: no code to check in with and no consent until a parent completes the family form at the desk.
 */
class ExpectedChild extends Model
{
    use BelongsToEvent;

    protected $fillable = ['event_id', 'code', 'child_name', 'contact_name', 'note', 'registration_id', 'added_by'];

    protected $hidden = ['child_name', 'contact_name', 'note'];

    protected $casts = [
        'child_name' => 'encrypted',
        'contact_name' => 'encrypted',
        'note' => 'encrypted',
    ];

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }

    public static function nextCode(int $eventId): string
    {
        $last = static::anyEvent()->where('event_id', $eventId)->orderByDesc('id')->value('code');
        $n = $last ? ((int) substr($last, 2)) + 1 : 1;
        do {
            $code = sprintf('E-%04d', $n++);
        } while (static::anyEvent()->where('code', $code)->exists()); // codes are unique across the install

        return $code;
    }

    /** Lower case, single spaces, no accents: how two spellings of one name are compared. */
    public static function key(?string $name): string
    {
        $plain = Str::ascii(mb_strtolower(trim((string) $name)));

        return preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9 ]/', '', $plain));
    }

    /** "Juma Example (teacher)" becomes "J. E. (teacher)": what organisers see in the list. */
    public static function initials(?string $name): string
    {
        $name = trim((string) $name);
        $role = preg_match('/\(([^)]{1,20})\)\s*$/u', $name, $m) ? ' ('.$m[1].')' : '';
        $words = preg_split('/[^\p{L}]+/u', preg_replace('/\([^)]*\)/u', ' ', $name), -1, PREG_SPLIT_NO_EMPTY);

        return trim(implode(' ', array_map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)).'.', array_slice($words, 0, 3))).$role);
    }

    /** The school or partner to put on the family form: the note up to the first ";", without a trailing " list". */
    public function partner(): string
    {
        $first = trim(explode(';', (string) $this->note)[0]);

        return str_ends_with(mb_strtolower($first), ' list') ? trim(mb_substr($first, 0, -5)) : '';
    }
}
