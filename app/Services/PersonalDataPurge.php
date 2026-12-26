<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BonusEntry;
use App\Models\CardVote;
use App\Models\ConsentGrant;
use App\Models\ConsentToken;
use App\Models\DeckAnswer;
use App\Models\DeclarationVote;
use App\Models\Event;
use App\Models\ExpectedChild;
use App\Models\FeedbackResponse;
use App\Models\Guardian;
use App\Models\Household;
use App\Models\IdeaCard;
use App\Models\Kiosk;
use App\Models\Organisation;
use App\Models\OutboundMessage;
use App\Models\PeoplesChoiceVote;
use App\Models\Rating;
use App\Models\Registration;
use App\Models\Remix;
use App\Models\TeamDevice;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Deletes one event's personal data, on that event's own date (DECISIONS 133). It only ever touches that event:
 * other events, their logs and everyone's sign-ins stay as they are. Running it again is harmless.
 */
class PersonalDataPurge
{
    public function __construct(private BackupService $backups) {}

    /** What identifies a person on a registration. The code, age, county and team stay, for anonymous statistics. */
    private const IDENTIFYING = ['first_name', 'child_name', 'access_needs', 'full_name', 'organisation', 'email', 'phone', 'qr_token'];

    public static function dueOn(Event $event): ?Carbon
    {
        $date = $event->setting('data_deletion_date');

        return $date ? Carbon::parse($date)->startOfDay() : null;
    }

    /** Events past their date that were never purged, or that hold personal data again (a late entry, a restore). */
    public function due(): Collection
    {
        return Event::query()->orderBy('id')->get()->filter(fn (Event $e) => ($on = self::dueOn($e)) && now()->gte($on)
            && ($e->purged_at === null || array_sum($this->counts($e)) > 0))->values();
    }

    /** @return array<string, int> what a purge of this event would remove */
    public function counts(Event $event): array
    {
        return $this->inside($event, fn () => [
            'teen registrations' => $this->identifiable()->where('role', 'teen')->count(),
            'adult registrations' => $this->identifiable()->where('role', '!=', 'teen')->count(),
            'guardians' => Guardian::query()->count(),
            'family forms' => Household::query()->count(),
            'pre-registered children' => ExpectedChild::query()->count(),
            'school consents' => ConsentGrant::query()->count(),
            'kiosks' => Kiosk::query()->count(),
            'consent tokens' => ConsentToken::query()->count(),
            'outbound messages' => $this->of($event, OutboundMessage::anyEvent())->count(),
        ]);
    }

    /** @return int how many older backups were replaced */
    public function run(Event $event): int
    {
        $this->inside($event, fn () => DB::transaction(function () use ($event) {
            ConsentToken::query()->delete();
            $this->of($event, OutboundMessage::anyEvent())->delete();
            Guardian::query()->delete();
            Household::query()->delete(); // the family forms: parent, emergency and companion details
            ExpectedChild::query()->delete(); // names from school lists
            ConsentGrant::query()->delete(); // school representatives' details (DECISIONS 109)
            Kiosk::query()->delete(); // a tablet left at the door stops working
            // Team outputs (cards, ratings, votes) are kept for the hand-over, but no longer say which teen made them.
            TeamDevice::query()->delete();
            foreach ([IdeaCard::class, Rating::class, DeckAnswer::class, BonusEntry::class, Remix::class] as $model) {
                $model::query()->update(['registration_id' => null]);
            }
            foreach ([DeclarationVote::class, PeoplesChoiceVote::class, CardVote::class] as $model) {
                $model::query()->where('voter', 'like', 'r:%')->get()->each(fn ($v) => $v->update(['voter' => 'x:'.$v->id]));
            }
            // Feedback stays for the report; the hash that stopped repeats goes.
            FeedbackResponse::query()->update(['voter_hash' => null]);
            Registration::query()->update(array_fill_keys(self::IDENTIFYING, null));
            // The audit log names staff and holds IP addresses; it goes too, leaving only how long it was.
            $entries = $this->of($event, AuditLog::query())->count();
            $this->of($event, AuditLog::query())->delete();
            $this->of($event, DB::table('notifications'), 'data->event_id')->delete();
            Audit::record('audit.purged', null, ['entries' => $entries]);
            Audit::record('data.purge');
        }));

        $replaced = $this->replaceBackups();
        // Last, so that a backup that could not be written is tried again the next night.
        $event->forceFill(['purged_at' => now()])->save();

        return $replaced;
    }

    /**
     * Older backups still hold what was just deleted. A site with one organisation gets a new, checked backup and
     * then loses the older ones. Where several share the backups, one organisation's date must not take away the
     * others' way back, so the older ones run out by themselves: BackupService keeps none for over KEEP days.
     */
    private function replaceBackups(): int
    {
        if (Organisation::query()->count() > 1) {
            return 0;
        }

        return $this->backups->deleteAll(except: basename($this->backups->run()));
    }

    private function identifiable(): Builder
    {
        return Registration::query()->where(function ($q) {
            foreach (self::IDENTIFYING as $column) {
                $q->orWhereNotNull($column);
            }
        });
    }

    /** This event's rows. Rows that name no event (an older backup, restored) count as the install's own event's. */
    private function of(Event $event, $query, string $column = 'event_id')
    {
        return $query->where(fn ($q) => $q->where($column, $event->id)
            ->when($event->slug === config('event.slug'), fn ($q) => $q->orWhereNull($column)));
    }

    /** Runs with this event as the current one, which is what the models' queries are limited to. */
    private function inside(Event $event, callable $do): mixed
    {
        $before = Event::current();
        Event::use($event);
        try {
            return $do();
        } finally {
            Event::use($before);
        }
    }
}
