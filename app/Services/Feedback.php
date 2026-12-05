<?php

namespace App\Services;

use App\Models\Event;
use App\Models\FeedbackResponse;
use App\Models\LiveState;
use App\Models\Registration;
use App\Models\TeamDevice;
use App\Support\WordFilter;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/**
 * Anonymous end-of-session feedback: five fixed 1-5 questions and one optional comment.
 * A response stores no team, code or name. Repeats are stopped with a keyed one-way hash of the
 * pass (or, for a main screen, the device), which the purge clears.
 */
class Feedback
{
    public static function questions(): array
    {
        return config('workspace.feedback.questions');
    }

    public static function form(): array
    {
        return [
            'questions' => collect(self::questions())->map(fn ($text, $key) => ['key' => $key, 'text' => $text])->values()->all(),
            'scale' => config('workspace.feedback.scale'),
            'commentMax' => (int) config('workspace.feedback.comment_max', 280),
        ];
    }

    /** Open from the feedback phase (config workspace.feedback.from) on, and once the run of show has finished. */
    public static function isOpen(Event $event): bool
    {
        $phases = $event->phases();
        $live = LiveState::for($event);
        $status = $live->status(count($phases));
        if ($status === 'finished') {
            return true;
        }
        if ($status === 'idle') {
            return false;
        }
        $from = collect($phases)->search(fn ($p) => $p['key'] === config('workspace.feedback.from', 'close'));

        return $from !== false && $live->phase_index >= $from;
    }

    /** A teen's pass counts once, whichever device they use; a shared main screen counts once. */
    public static function key(?Registration $r, ?TeamDevice $device = null): string
    {
        $id = $r ? 'r:'.$r->id : 'd:'.$device?->id;

        return hash_hmac('sha256', 'feedback|'.$id, (string) config('app.key'));
    }

    public static function sent(Event $event, string $key): bool
    {
        return FeedbackResponse::query()->where('event_id', $event->id)->where('voter_hash', $key)->exists();
    }

    /** Validates and stores one response. Throws a ValidationException if it is closed or already sent. */
    public static function submit(Event $event, string $key, array $input): FeedbackResponse
    {
        if (! self::isOpen($event)) {
            throw ValidationException::withMessages(['feedback' => 'Feedback opens at the end of the session.']);
        }
        if (self::sent($event, $key)) {
            throw ValidationException::withMessages(['feedback' => 'Feedback from here has already been sent. Thank you!']);
        }
        $answers = [];
        foreach (array_keys(self::questions()) as $q) {
            $v = $input['answers'][$q] ?? null;
            if (! is_numeric($v) || (int) $v < 1 || (int) $v > 5) {
                throw ValidationException::withMessages(["answers.$q" => 'Please choose an answer for every question.']);
            }
            $answers[$q] = (int) $v;
        }
        $max = (int) config('workspace.feedback.comment_max', 280);
        $comment = trim((string) ($input['comment'] ?? ''));
        if (mb_strlen($comment) > $max) {
            throw ValidationException::withMessages(['comment' => "Keep the comment to $max characters."]);
        }

        try {
            return FeedbackResponse::query()->create([
                'event_id' => $event->id,
                'voter_hash' => $key,
                'answers' => $answers,
                'comment' => $comment !== '' ? $comment : null,
                'comment_status' => $comment !== '' ? 'pending' : 'none',
                'flags' => $comment !== '' ? (WordFilter::flags($comment) ?: null) : null,
            ]);
        } catch (QueryException) {
            // Two taps at once: the unique index keeps one.
            throw ValidationException::withMessages(['feedback' => 'Feedback from here has already been sent. Thank you!']);
        }
    }

    /** Averages per question (1 decimal) and the response count. */
    public static function summary(Event $event): array
    {
        $all = FeedbackResponse::query()->where('event_id', $event->id)->get();

        return [
            'count' => $all->count(),
            'questions' => collect(self::questions())->map(fn ($text, $key) => [
                'key' => $key,
                'text' => $text,
                'average' => $all->count() ? round($all->avg(fn ($r) => $r->answers[$key] ?? 0), 1) : null,
                'spread' => collect(range(1, 5))->map(fn ($n) => $all->filter(fn ($r) => ($r->answers[$key] ?? null) === $n)->count())->all(),
            ])->values()->all(),
        ];
    }

    public static function comments(Event $event, string $status): array
    {
        return FeedbackResponse::query()->where('event_id', $event->id)->where('comment_status', $status)->orderBy('id')->get()
            ->map(fn (FeedbackResponse $r) => ['id' => $r->id, 'text' => $r->comment, 'flags' => $r->flags ?: []])->all();
    }
}
