<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One payment for a plan through Paystack (ROADMAP-V5 C2, DECISIONS 132). Made pending when the organiser goes to pay,
 * settled once, by whichever of the return page and Paystack's webhook comes first. The amount is in the currency's
 * subunit, as Paystack counts it.
 */
class Payment extends Model
{
    public const PENDING = 'pending';

    public const PAID = 'paid';

    public const FAILED = 'failed';

    /** Paystack said paid, but not the amount or currency we asked for: nothing changes, and staff look at it. */
    public const MISMATCH = 'mismatch';

    /** Paid, then paid back in full: the plan time it bought is taken back (DECISIONS 134). */
    public const REFUNDED = 'refunded';

    protected $fillable = ['organisation_id', 'user_id', 'reference', 'plan', 'period', 'amount', 'currency', 'email', 'status', 'channel', 'paid_at', 'covers_until', 'receipt_number', 'seconds', 'refunded_at'];

    protected $casts = ['paid_at' => 'datetime', 'covers_until' => 'datetime', 'amount' => 'integer', 'seconds' => 'integer', 'refunded_at' => 'datetime'];

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The amount as people read it, e.g. "KES 4,000". */
    public function money(): string
    {
        return $this->currency.' '.number_format($this->amount / 100, $this->amount % 100 ? 2 : 0);
    }
}
