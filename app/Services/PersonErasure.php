<?php

namespace App\Services;

use App\Models\BonusEntry;
use App\Models\CardVote;
use App\Models\ConsentToken;
use App\Models\DeckAnswer;
use App\Models\DeclarationVote;
use App\Models\Event;
use App\Models\ExpectedChild;
use App\Models\FeedbackResponse;
use App\Models\Guardian;
use App\Models\Household;
use App\Models\IdeaCard;
use App\Models\OutboundMessage;
use App\Models\PeoplesChoiceVote;
use App\Models\Rating;
use App\Models\Registration;
use App\Models\Remix;
use App\Models\Team;
use App\Models\TeamDevice;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Deletes one person's details, when they or their parent ask, or after they withdrew (DECISIONS 137). What stays is
 * what stays after the event's own purge (PersonalDataPurge): the code, age and county, and the team's work without
 * who made it. Works on the event that is open.
 */
class PersonErasure
{
    /** How long a withdrawn registration keeps its details, in case it was a mistake. The public pages promise this. */
    public const WITHDRAWN_DAYS = 14;

    /** Registrations that still hold something about a person: on their own row, or a parent's details. */
    public static function identifiable(): Builder
    {
        return Registration::query()->where(function ($q) {
            foreach (PersonalDataPurge::IDENTIFYING as $column) {
                $q->orWhereNotNull($column);
            }
            $q->orWhereHas('guardian')->orWhereNotNull('household_id');
        });
    }

    /** Withdrawn, or declined by the parent, over WITHDRAWN_DAYS ago. */
    public static function overdue(): Builder
    {
        return self::identifiable()->where('status', 'withdrawn')->where('updated_at', '<', now()->subDays(self::WITHDRAWN_DAYS));
    }

    public function erase(Registration $registration): void
    {
        DB::transaction(function () use ($registration) {
            $id = $registration->id;
            if ($registration->guardian && ! $registration->consent_basis) {
                $registration->consent_basis = 'guardian'; // or, with the parent gone, it would read as the organiser's own
            }
            ConsentToken::query()->whereIn('guardian_id', Guardian::query()->select('id')->where('registration_id', $id))->delete();
            Guardian::query()->where('registration_id', $id)->delete();
            OutboundMessage::anyEvent()->where('registration_id', $id)->delete();
            ExpectedChild::query()->where('registration_id', $id)->delete();
            $this->leaveHousehold($registration);

            // The team keeps its work, which no longer says who made it.
            TeamDevice::query()->where('registration_id', $id)->delete();
            Team::query()->where('rep_registration_id', $id)->update(['rep_registration_id' => null]);
            foreach ([IdeaCard::class, Rating::class, DeckAnswer::class, BonusEntry::class, Remix::class] as $model) {
                $model::query()->where('registration_id', $id)->update(['registration_id' => null]);
            }
            foreach ([DeclarationVote::class, PeoplesChoiceVote::class, CardVote::class] as $model) {
                $model::query()->where('voter', 'r:'.$id)->get()->each(fn ($v) => $v->update(['voter' => 'x:'.$v->id]));
            }
            FeedbackResponse::query()->where('voter_hash', Feedback::key($registration))->update(['voter_hash' => null]);

            $registration->forceFill(array_fill_keys(PersonalDataPurge::IDENTIFYING, null) + ['household_id' => null]);
            // Somebody who came still counts as having come. Anybody else gives up their place.
            if ($registration->status !== 'checked_in') {
                $registration->forceFill(['status' => 'withdrawn', 'team_id' => null]);
            }
            $registration->save();
            Audit::record('registration.erase', $registration->code);
        });
    }

    /** Every overdue registration of the open event. @return int how many */
    public function eraseOverdue(): int
    {
        return self::overdue()->get()->each(fn (Registration $r) => $this->erase($r))->count();
    }

    /** The family form holds the parent's details for all their children, so it goes with the last of them. */
    private function leaveHousehold(Registration $registration): void
    {
        if (! $registration->household_id) {
            return;
        }
        $others = Registration::query()->where('household_id', $registration->household_id)->whereKeyNot($registration->id);
        if ($others->doesntExist()) {
            Household::query()->whereKey($registration->household_id)->delete();
        }
    }
}
