<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['event_id', 'user_id', 'action', 'subject', 'meta', 'ip'];

    protected $casts = ['meta' => 'array', 'created_at' => 'datetime'];

    /** What each action means, in the words the audit page shows. */
    public const LABELS = [
        'settings.update' => 'Changed event settings',
        'score.save' => 'Saved a judging score',
        'team.draw' => 'Ran the team draw',
        'team.devices_reset' => 'Signed out a team\'s screens',
        'registration.clear' => 'Changed an adult\'s clearance',
        'registration.withdraw' => 'Withdrew a registration',
        'registration.erase' => 'Deleted a person\'s details',
        'safeguarding.view' => 'Opened names and guardian contacts',
        'moderation.line' => 'Moderated a declaration line',
        'moderation.feedback' => 'Moderated a feedback comment',
        'export.registrations' => 'Exported the registrations list',
        'export.handover' => 'Downloaded the hand-over report',
        'export.lawyers_hub' => 'Downloaded the organisation\'s export',
        'certificates.send' => 'Sent certificate links',
        'account.sign_out_others' => 'Signed out their other devices',
        'backup.run' => 'Made a backup',
        'backup.download' => 'Downloaded a backup',
        'backup.restore' => 'Restored a backup',
        'account.two_factor' => 'Changed their two-step sign-in',
        'staff.two_factor_reset' => 'Reset a staff member\'s two-step sign-in',
        'auth.google' => 'Signed in with Google',
        'auth.passkey' => 'Signed in with a passkey',
        'team.rep' => 'Picked or cleared a team\'s group rep',
        'team.mentor' => 'Moved a mentor to another team',
        'team.locked' => 'Locked or unlocked a team',
        'wall.link' => 'Made a new link for the live wall',
        'wall.scene' => 'Changed what the live wall shows',
        'team.group' => 'Moved a whole group to a team',
        'consent.school' => 'Recorded a school representative\'s consent',
        'consent.self' => 'An adult registered and consented for themselves',
        'kiosk.made' => 'Made a walk-in kiosk',
        'kiosk.link' => 'Made a new kiosk start link',
        'kiosk.started' => 'A kiosk was started on a tablet',
        'kiosk.stopped' => 'Stopped a kiosk',
        'kiosk.registered' => 'Someone registered at a kiosk',
        'brand.saved' => 'Changed the organisation\'s branding',
        'brand.profile' => 'Changed the organisation\'s emails, footer or partners',
        'consent.paper' => 'Added students on a signed paper form',
        'judging.shortlist' => 'Saved the shortlist of teams that pitch',
        'students.added' => 'Added students signed up with the organisers',
        'students.cards' => 'Printed pass cards for students added at the desk',
        'account.passkey' => 'Added or removed a passkey',
        'staff.invited' => 'Invited somebody with a login to join the staff',
        'staff.invite_accepted' => 'Accepted an invitation to join the staff',
        'staff.invite_declined' => 'Declined an invitation to join the staff',
        'staff.invite_cancelled' => 'Cancelled a staff invitation',
        'organisation.plan_started' => 'A plan that was waiting started',
        'organisation.refunded' => 'A plan payment was refunded',
        'organisation.part_refund' => 'A plan payment was partly refunded',
        'organisation.payment_disputed' => 'A plan payment is disputed',
        'staff.manage' => 'Added or changed a staff login',
        'staff.imported' => 'Added a list of mentors and judges',
        'staff.onboarded' => 'Sent a mentor or judge the onboarding email',
        'data.reset' => 'Reset all registrations',
        'data.purge' => 'Purged personal data',
        'audit.purged' => 'Audit log cleared with the personal-data purge',
    ];

    /** Only one organisation's entries: those of its events (DECISIONS 133). */
    public function scopeOfOrganisation(Builder $query, int $organisationId): Builder
    {
        return $query->whereIn('event_id', Event::query()->select('id')->where('organisation_id', $organisationId));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
