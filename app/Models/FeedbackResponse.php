<?php

namespace App\Models;

use App\Models\Concerns\BelongsToEvent;

use Illuminate\Database\Eloquent\Model;

/** One anonymous feedback form. It holds no team, code or name: only a one-way hash to stop repeats. */
class FeedbackResponse extends Model
{
    use BelongsToEvent;

    protected $fillable = ['event_id', 'voter_hash', 'answers', 'comment', 'comment_status', 'flags'];

    protected $casts = ['answers' => 'array', 'flags' => 'array'];

    protected $hidden = ['voter_hash'];
}
