<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\BillingController;
use App\Http\Controllers\Admin\BrandingController;
use App\Http\Controllers\Admin\ChallengeController;
use App\Http\Controllers\Admin\ConsentSetupController;
use App\Http\Controllers\Admin\DeckController as AdminDeckController;
use App\Http\Controllers\Admin\DeliverablesController;
use App\Http\Controllers\Admin\DomainController;
use App\Http\Controllers\Admin\EventsController;
use App\Http\Controllers\Admin\ExpectedController;
use App\Http\Controllers\Admin\FamilyController;
use App\Http\Controllers\Admin\HealthController;
use App\Http\Controllers\Admin\IdeasController;
use App\Http\Controllers\Admin\JudgingController;
use App\Http\Controllers\Admin\KioskAdminController;
use App\Http\Controllers\Admin\LiveController as AdminLiveController;
use App\Http\Controllers\Admin\SearchController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\WorkspaceController as AdminWorkspaceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BrandFileController;
use App\Http\Controllers\ClientErrorController;
use App\Http\Controllers\ConsentController;
use App\Http\Controllers\ConsentPathsController;
use App\Http\Controllers\DeployController;
use App\Http\Controllers\EventLinkController;
use App\Http\Controllers\FamilyFormController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\JudgeController;
use App\Http\Controllers\KioskController;
use App\Http\Controllers\LiveController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\MentorController;
use App\Http\Controllers\MyDayController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PassController;
use App\Http\Controllers\PasskeyController;
use App\Http\Controllers\PaystackWebhookController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\RoomVoteController;
use App\Http\Controllers\SignupController;
use App\Http\Controllers\StaffInvitationController;
use App\Http\Controllers\StaffWelcomeController;
use App\Http\Controllers\TeamJoinController;
use App\Http\Controllers\TeamWorkspaceController;
use App\Http\Controllers\TlsCheckController;
use App\Http\Controllers\WallController;
use App\Http\Middleware\EnsureTeamDevice;
use App\Http\Middleware\HandleInertiaRequests;
use App\Support\ContentPolicy;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// An event's own link (ROADMAP-V5 B1, DECISIONS 118): /e/{slug} opens that event in this browser, then the page.
Route::get('/manifest.webmanifest', ManifestController::class)->name('manifest');
// An organisation's own logo or favicon (DECISIONS 121).
Route::get('/brand-files/{organisation:slug}/{name}', [BrandFileController::class, 'show'])
    ->where('name', BrandFileController::NAME)->middleware('throttle:120,1')->name('brand.file');
// For the web server's on-demand certificates: is this address one of ours? (DECISIONS 124)
Route::get('/_domains/tls-check', TlsCheckController::class)->middleware('throttle:120,1')->name('domains.tls');
Route::get('/e/{slug}/{rest?}', EventLinkController::class)->where('slug', '[a-z0-9-]+')->where('rest', '.*')
    ->middleware('throttle:60,1')->name('event.link');

// Public site
Route::get('/', [PublicController::class, 'home'])->name('home');
// Hatua's product page (DECISIONS 127): also the Hatua site's front page; here for a browser that opened an event.
Route::get('/hatua', [ProductController::class, 'show'])->name('hatua');
Route::get('/how-it-works', [PublicController::class, 'how'])->name('how');
Route::get('/parents', [PublicController::class, 'parents'])->name('parents');
Route::get('/privacy', [PublicController::class, 'privacy'])->name('privacy');
Route::get('/ideas', [PublicController::class, 'ideas'])->name('ideas');
Route::get('/register', [PublicController::class, 'register'])->middleware('registration.open')->name('register');
Route::post('/register', [RegistrationController::class, 'store'])->middleware(['registration.open', 'throttle:10,1'])->name('register.store');
Route::get('/register/sent', [RegistrationController::class, 'sent'])->name('register.sent');

// Language switch (Kiswahili only once an organiser has switched it on after review)
Route::post('/language/{locale}', [PublicController::class, 'language'])->middleware('throttle:30,1')->name('language');

// Toto Tech Festival family form, public (DECISIONS 104)
Route::get('/family', [FamilyFormController::class, 'show'])->middleware('registration.open')->name('family');
Route::post('/family', [FamilyFormController::class, 'store'])->middleware(['registration.open', 'throttle:consent-form'])->name('family.store');

// School representative consent and adult self-registration, public (DECISIONS 109)
Route::get('/school', [ConsentPathsController::class, 'school'])->middleware('registration.open')->name('school');
Route::post('/school', [ConsentPathsController::class, 'schoolStore'])->middleware(['registration.open', 'throttle:consent-form'])->name('school.store');
Route::get('/participant', [ConsentPathsController::class, 'join'])->middleware('registration.open')->name('participant');
Route::post('/participant', [ConsentPathsController::class, 'joinStore'])->middleware(['registration.open', 'throttle:consent-form'])->name('participant.store');

// Walk-in kiosk at the door (ROADMAP-V5 A2, DECISIONS 116): started from an organiser's one-time link, no sign-in.
Route::get('/kiosk', [KioskController::class, 'show'])->middleware('registration.open')->name('kiosk');
Route::get('/kiosk/start/{token}', [KioskController::class, 'start'])->name('kiosk.start');
Route::post('/kiosk/start/{token}', [KioskController::class, 'startStore'])->middleware('throttle:10,1')->name('kiosk.start.store');
Route::post('/kiosk/self', [KioskController::class, 'storeSelf'])->middleware(['registration.open', 'throttle:consent-form'])->name('kiosk.self');
Route::post('/kiosk/family', [KioskController::class, 'storeFamily'])->middleware(['registration.open', 'throttle:consent-form'])->name('kiosk.family');

// Guardian consent (single-use signed token) and passes
Route::get('/consent/declined', [ConsentController::class, 'declined'])->name('consent.declined');
Route::get('/consent/{token}', [ConsentController::class, 'show'])->name('consent.show');
Route::post('/consent/{token}', [ConsentController::class, 'store'])->middleware('throttle:10,1')->name('consent.store');
Route::get('/pass/{token}', [PassController::class, 'show'])->name('pass.show');
Route::get('/pass/{token}/qr.svg', [PassController::class, 'qr'])->name('pass.qr');
Route::get('/pass/{token}/certificate.pdf', [PassController::class, 'certificate'])->middleware('throttle:20,1')->name('pass.certificate');

// Team workspace: no accounts. A main screen joins with the team's code, a teen's phone with their own pass.
Route::get('/join', [TeamJoinController::class, 'show'])->name('team.join');
Route::post('/join', [TeamJoinController::class, 'store'])->middleware('throttle:team-join')->name('team.join.store');
Route::get('/pass/{token}/vote', [RoomVoteController::class, 'show'])->name('pass.vote');
Route::post('/pass/{token}/vote/line/{line}', [RoomVoteController::class, 'line'])->middleware('throttle:team-device')->name('pass.vote.line');
Route::post('/pass/{token}/vote/team', [RoomVoteController::class, 'team'])->middleware('throttle:team-device')->name('pass.vote.team');
Route::get('/pass/{token}/feedback', [FeedbackController::class, 'show'])->name('pass.feedback');
Route::post('/pass/{token}/feedback', [FeedbackController::class, 'store'])->middleware('throttle:team-device')->name('pass.feedback.store');
Route::post('/pass/{token}/join', [TeamJoinController::class, 'fromPass'])->middleware('throttle:team-join')->name('pass.join');
Route::post('/team/leave', [TeamJoinController::class, 'leave'])->name('team.leave');
Route::middleware([EnsureTeamDevice::class, 'throttle:team-device'])->prefix('team')->name('team.')->group(function () {
    Route::get('/', [TeamWorkspaceController::class, 'show'])->name('show');
    Route::get('/state', [TeamWorkspaceController::class, 'state'])->name('state');
    Route::post('/cards', [TeamWorkspaceController::class, 'addCard'])->name('cards.store');
    Route::delete('/cards/{card}', [TeamWorkspaceController::class, 'deleteCard'])->name('cards.delete');
    Route::post('/cards/{card}/vote', [TeamWorkspaceController::class, 'vote'])->name('cards.vote');
    Route::post('/ratings', [TeamWorkspaceController::class, 'rate'])->name('ratings');
    Route::post('/deck', [TeamWorkspaceController::class, 'deck'])->name('deck');
    Route::post('/bonus', [TeamWorkspaceController::class, 'bonus'])->name('bonus');
    Route::post('/remix', [TeamWorkspaceController::class, 'remix'])->name('remix');
    Route::post('/feedback', [TeamWorkspaceController::class, 'feedback'])->name('feedback');
    Route::post('/vote/line/{line}', [TeamWorkspaceController::class, 'roomLine'])->name('vote.line');
    Route::post('/vote/team', [TeamWorkspaceController::class, 'roomTeam'])->name('vote.team');
    Route::post('/lock', [TeamWorkspaceController::class, 'lock'])->name('lock');
});

// Live wall: no login, unguessable token
Route::get('/wall/{token}', [WallController::class, 'show'])->name('wall.show');
Route::get('/wall/{token}/data', [WallController::class, 'data'])->name('wall.data');

// Shared run-of-show clock: polled by every screen, so no session or cookies.
Route::get('/live/state', [LiveController::class, 'state'])->withoutMiddleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
    HandleInertiaRequests::class,
])->name('live.state');

Route::post('/_deploy/opcache-reset', [DeployController::class, 'opcacheReset']);

// Browsers tell us here what the content policy stopped, or would stop (DECISIONS 147). No session, no CSRF check.
Route::post('/csp-report', function (Request $request) {
    ContentPolicy::record($request);

    return response()->noContent();
})->middleware('throttle:30,1')->withoutMiddleware([
    EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class,
    PreventRequestForgery::class, HandleInertiaRequests::class,
])->name('csp.report');

// Errors in a visitor's browser, from public and staff pages only (DECISIONS 155). A closing page sends no CSRF token.
Route::post('/client-errors', [ClientErrorController::class, 'store'])->middleware('throttle:30,1')
    ->withoutMiddleware([PreventRequestForgery::class])->name('client-errors');

// Paystack tells us of payments (ROADMAP-V5 C2, DECISIONS 132): signed with our secret key, outside the CSRF check.
Route::post('/paystack/webhook', PaystackWebhookController::class)->middleware('throttle:60,1')->name('paystack.webhook');

// Auth
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:login');
    Route::get('/two-factor-challenge', [AuthController::class, 'challenge'])->name('two-factor.challenge');
    Route::get('/auth/google', [AuthController::class, 'google'])->middleware('throttle:20,1')->name('auth.google');
    Route::get('/auth/google/callback', [AuthController::class, 'googleCallback'])->middleware('throttle:20,1');
    Route::post('/two-factor-challenge', [AuthController::class, 'challengeStore'])->middleware('throttle:20,1');
    Route::post('/two-factor-challenge/email', [AuthController::class, 'challengeEmail'])->middleware('throttle:10,1')->name('two-factor.email');
    Route::post('/passkeys/login/options', [PasskeyController::class, 'loginOptions'])->middleware('throttle:30,1')->name('passkeys.login-options');
    Route::post('/passkeys/login', [PasskeyController::class, 'login'])->middleware('throttle:20,1')->name('passkeys.login');
});
// An organisation signs itself up, on the Hatua site (ROADMAP-V5 Part C, DECISIONS 131).
Route::middleware('guest')->group(function () {
    Route::get('/start', [SignupController::class, 'show'])->name('signup');
    Route::post('/start', [SignupController::class, 'store'])->middleware('throttle:5,10')->name('signup.store');
});
// New staff set their password from the emailed link (DECISIONS 89).
Route::middleware('guest')->group(function () {
    Route::get('/staff/welcome/{token}', [StaffWelcomeController::class, 'show'])->middleware('throttle:30,1')->name('staff.welcome');
    Route::post('/staff/welcome', [StaffWelcomeController::class, 'store'])->middleware('throttle:10,1')->name('staff.welcome.store');
});
// A role offered to somebody who already has a login (DECISIONS 134): they sign in as themselves and answer it.
Route::middleware(['auth', 'staff.verified', 'two-factor'])->group(function () {
    Route::get('/staff/invitation/{token}', [StaffInvitationController::class, 'show'])->middleware('throttle:30,1')->name('staff.invitation');
    Route::post('/staff/invitation/{token}', [StaffInvitationController::class, 'answer'])->middleware('throttle:10,1')->name('staff.invitation.answer');
});
Route::post('/logout', [AuthController::class, 'destroy'])->middleware('auth')->name('logout');

// Staff email check (roadmap v3, J3): every login confirms its address before anything else opens.
Route::middleware('auth')->group(function () {
    Route::get('/email/verify', [AccountController::class, 'verifyNotice'])->name('verification.notice');
    Route::post('/email/verify', [AccountController::class, 'verifySend'])->middleware('throttle:6,1')->name('verification.send');
    Route::get('/email/verify/{id}/{hash}', [AccountController::class, 'verify'])->middleware(['signed', 'throttle:20,1'])->name('verification.verify');
});

// Staff account (roadmap v3, J2): confirm the password before dangerous actions; signed-in devices
Route::middleware(['auth', 'staff.verified'])->group(function () {
    Route::get('/account', [AccountController::class, 'show'])->name('account');
    Route::get('/notifications', [NotificationController::class, 'index'])->middleware('throttle:60,1')->name('notifications');
    Route::post('/notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/notifications/{id}/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::get('/confirm-password', [AccountController::class, 'confirmForm'])->name('password.confirm');
    Route::post('/confirm-password', [AccountController::class, 'confirm'])->middleware('throttle:10,1');
    Route::post('/account/two-factor', [AccountController::class, 'twoFactorBegin'])->middleware('confirm.password')->name('two-factor.begin');
    Route::post('/account/two-factor/confirm', [AccountController::class, 'twoFactorConfirm'])->middleware('throttle:20,1')->name('two-factor.confirm');
    Route::post('/account/two-factor/recovery-codes', [AccountController::class, 'twoFactorRecoveryCodes'])->middleware('confirm.password')->name('two-factor.recovery');
    Route::delete('/account/two-factor', [AccountController::class, 'twoFactorDisable'])->middleware('confirm.password')->name('two-factor.disable');
    Route::post('/account/passkeys/options', [PasskeyController::class, 'createOptions'])->middleware(['confirm.password', 'throttle:20,1'])->name('passkeys.options');
    Route::post('/account/passkeys', [PasskeyController::class, 'store'])->middleware('throttle:20,1')->name('passkeys.store');
    Route::delete('/account/passkeys/{id}', [PasskeyController::class, 'destroy'])->middleware('confirm.password')->name('passkeys.destroy');
    Route::post('/account/sign-out-others', [AccountController::class, 'signOutOthers'])->middleware('confirm.password')->name('account.sign-out-others');
});

// My day (roadmap v4): where every staff login lands
Route::middleware(['auth', 'staff.verified', 'two-factor'])->group(function () {
    Route::get('/my-day', [MyDayController::class, 'show'])->name('my-day');
    Route::post('/my-day/notices', [MyDayController::class, 'notice'])->middleware(['can:organise', 'throttle:staff-notice'])->name('my-day.notice');
});

// The questions on the hall screen, for teams writing on paper (DECISIONS 106): mentors and organisers
Route::get('/present/questions', [MentorController::class, 'project'])->middleware(['auth', 'can:mentor', 'staff.verified', 'two-factor'])->name('present.questions');

// Present mode for the hall screen (organisers only)
Route::get('/present/{team}', [AdminDeckController::class, 'present'])->middleware(['auth', 'can:organise', 'staff.verified', 'two-factor'])->name('present');

// Organiser dashboard
Route::middleware(['auth', 'can:organise', 'staff.verified', 'two-factor'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminController::class, 'overview'])->name('overview');
    // The header's search (DECISIONS 135): codes, teams, staff and events. Never a child's name.
    Route::get('/search', SearchController::class)->middleware('throttle:120,1')->name('search');
    Route::get('/registrations', [AdminController::class, 'registrations'])->name('registrations');
    Route::get('/registrations/export', [AdminController::class, 'export'])->middleware('confirm.password:download')->name('export');
    Route::post('/registrations/resend-all', [AdminController::class, 'resendAll'])->name('resend-all');
    Route::post('/registrations/{registration}/resend', [AdminController::class, 'resend'])->name('resend');
    Route::post('/registrations/{registration}/clear', [AdminController::class, 'clear'])->name('clear');
    Route::post('/registrations/{registration}/withdraw', [AdminController::class, 'withdraw'])->name('withdraw');
    Route::post('/registrations/{registration}/erase', [AdminController::class, 'erase'])->middleware(['can:see-names', 'confirm.password', 'throttle:30,1'])->name('erase');
    Route::get('/messages', [AdminController::class, 'messages'])->name('messages');
    Route::get('/health', [HealthController::class, 'show'])->middleware('can:run-site')->name('health');
    Route::post('/health/test-email', [HealthController::class, 'testEmail'])->middleware(['can:run-site', 'throttle:5,10'])->name('health.test-email');
    Route::get('/settings', [SettingsController::class, 'edit'])->name('settings');
    // The organisation's events and the event builder (ROADMAP-V5 B3, DECISIONS 125).
    Route::get('/events', [EventsController::class, 'index'])->name('events');
    Route::get('/events/new', [EventsController::class, 'create'])->name('events.create');
    Route::post('/events', [EventsController::class, 'store'])->middleware('throttle:10,1')->name('events.store');
    Route::get('/event/basics', [EventsController::class, 'edit'])->name('events.basics');
    Route::post('/event/basics', [EventsController::class, 'update'])->middleware('throttle:20,1')->name('events.basics.update');
    Route::post('/event/publish', [EventsController::class, 'publish'])->middleware('throttle:20,1')->name('events.publish');
    Route::get('/event/challenge', [ChallengeController::class, 'edit'])->name('events.challenge');
    Route::post('/event/challenge', [ChallengeController::class, 'update'])->middleware('throttle:20,1')->name('events.challenge.update');
    Route::get('/event/consent', [ConsentSetupController::class, 'edit'])->name('events.consent');
    Route::post('/event/consent', [ConsentSetupController::class, 'update'])->middleware('throttle:20,1')->name('events.consent.update');
    Route::get('/event/deliverables', [DeliverablesController::class, 'edit'])->name('events.deliverables');
    Route::post('/event/deliverables', [DeliverablesController::class, 'update'])->middleware('throttle:20,1')->name('events.deliverables.update');
    Route::get('/event/judging', [JudgingController::class, 'edit'])->name('events.judging');
    Route::post('/event/judging', [JudgingController::class, 'update'])->middleware('throttle:20,1')->name('events.judging.update');
    // The organisation's plan (ROADMAP-V5 Part C, DECISIONS 131).
    Route::get('/billing', [BillingController::class, 'show'])->name('billing');
    Route::post('/billing/checkout', [BillingController::class, 'checkout'])->middleware('throttle:10,1')->name('billing.checkout');
    Route::get('/billing/return', [BillingController::class, 'return'])->name('billing.return');
    Route::get('/branding', [BrandingController::class, 'edit'])->name('branding');
    Route::post('/branding', [BrandingController::class, 'update'])->middleware('throttle:20,1')->name('branding.update');
    Route::post('/branding/profile', [BrandingController::class, 'profile'])->middleware('throttle:20,1')->name('branding.profile');
    Route::post('/branding/domain', [DomainController::class, 'update'])->middleware('throttle:20,1')->name('branding.domain');
    Route::post('/branding/domain/verify', [DomainController::class, 'verify'])->middleware('throttle:10,1')->name('branding.domain.verify');
    Route::delete('/branding/domain', [DomainController::class, 'destroy'])->middleware('throttle:20,1')->name('branding.domain.destroy');
    Route::get('/staff', [AccountController::class, 'staff'])->name('staff');
    Route::post('/staff', [StaffController::class, 'store'])->middleware(['confirm.password', 'throttle:20,1'])->name('staff.store');
    Route::post('/staff/import', [StaffController::class, 'import'])->middleware(['confirm.password', 'throttle:10,1'])->name('staff.import');
    Route::post('/staff/onboard-all', [StaffController::class, 'onboardAll'])->middleware(['confirm.password', 'throttle:5,1'])->name('staff.onboard-all');
    Route::post('/staff/{user}/onboard', [StaffController::class, 'onboard'])->middleware(['confirm.password', 'throttle:30,1'])->name('staff.onboard');
    Route::post('/staff/invitations/{invitation}/cancel', [StaffController::class, 'cancelInvitation'])->middleware('confirm.password')->name('staff.invitations.cancel');
    Route::put('/staff/{user}', [StaffController::class, 'update'])->middleware('confirm.password')->name('staff.update');
    Route::post('/staff/{user}/disable', [StaffController::class, 'disable'])->middleware('confirm.password')->name('staff.disable');
    Route::post('/staff/{user}/enable', [StaffController::class, 'enable'])->middleware('confirm.password')->name('staff.enable');
    Route::post('/staff/{user}/remove', [StaffController::class, 'remove'])->middleware('confirm.password')->name('staff.remove');
    Route::post('/staff/{user}/link', [StaffController::class, 'link'])->middleware(['confirm.password', 'throttle:10,1'])->name('staff.link');
    Route::post('/staff/{user}/reset-two-factor', [AccountController::class, 'staffResetTwoFactor'])->middleware('confirm.password')->name('staff.reset-two-factor');
    Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::post('/backups', [SettingsController::class, 'backupNow'])->middleware(['can:run-site', 'throttle:3,10'])->name('backups.run');
    Route::get('/backups/{name}', [SettingsController::class, 'backupDownload'])->middleware(['can:download-backups', 'confirm.password:download'])->name('backups.download');
    Route::get('/live', [AdminLiveController::class, 'show'])->name('live');
    Route::post('/live/lightning', [AdminLiveController::class, 'fireLightning'])->name('live.lightning');
    Route::post('/live/votes', [AdminLiveController::class, 'votes'])->name('live.votes');
    Route::get('/live/open-work', [AdminLiveController::class, 'openWork'])->name('live.open-work');
    Route::get('/ideas', [IdeasController::class, 'edit'])->name('ideas');
    Route::post('/ideas/publish', [IdeasController::class, 'publish'])->name('ideas.publish');
    Route::post('/feedback/{response}', [App\Http\Controllers\Admin\FeedbackController::class, 'comment'])->name('feedback.comment');
    Route::post('/ideas/{team}', [IdeasController::class, 'respond'])->name('ideas.respond');
    Route::get('/declaration.pdf', [AdminLiveController::class, 'declarationPdf'])->name('declaration.pdf');
    Route::post('/live/wall', [AdminLiveController::class, 'wall'])->name('live.wall');
    Route::post('/live/{action}', [AdminLiveController::class, 'control'])->name('live.control');
    Route::get('/briefing', [AdminController::class, 'briefing'])->name('briefing');
    Route::post('/briefing/remind', [AdminController::class, 'briefingSend'])->middleware('throttle:6,1')->name('briefing.remind');
    Route::get('/check-in', [AdminController::class, 'checkin'])->name('checkin');
    Route::post('/check-in', [AdminController::class, 'checkinStore'])->name('checkin.store');
    Route::get('/families', [FamilyController::class, 'index'])->name('families');
    Route::post('/families', [FamilyController::class, 'store'])->middleware('throttle:60,1')->name('families.store');
    Route::get('/families/expected', [ExpectedController::class, 'index'])->name('expected');
    Route::post('/families/expected', [ExpectedController::class, 'import'])->middleware('throttle:20,1')->name('expected.import');
    Route::delete('/families/expected/{expected}', [ExpectedController::class, 'destroy'])->name('expected.destroy');
    Route::post('/families/school-consent', [ExpectedController::class, 'schoolConsent'])->middleware('throttle:school-consent')->name('expected.school');
    Route::post('/check-in/students', [AdminController::class, 'addStudents'])->middleware('throttle:30,1')->name('students.store');
    Route::get('/check-in/pass-cards.pdf', [AdminController::class, 'passCards'])->middleware(['confirm.password', 'throttle:20,1'])->name('students.cards');
    Route::get('/kiosks', [KioskAdminController::class, 'index'])->name('kiosks');
    Route::post('/kiosks', [KioskAdminController::class, 'store'])->middleware('throttle:20,1')->name('kiosks.store');
    Route::post('/kiosks/{kiosk}/link', [KioskAdminController::class, 'link'])->middleware('throttle:20,1')->name('kiosks.link');
    Route::post('/kiosks/{kiosk}/stop', [KioskAdminController::class, 'stop'])->name('kiosks.stop');
    Route::get('/check-in/sheet.pdf', [AdminController::class, 'checkinSheet'])->name('checkin.sheet');
    Route::get('/teams', [AdminController::class, 'teams'])->name('teams');
    Route::post('/teams/draw', [AdminController::class, 'draw'])->name('teams.draw');
    Route::post('/teams/mentors/{user}', [AdminController::class, 'moveMentor'])->name('teams.mentors.move');
    // Making and changing teams by hand (DECISIONS 107).
    Route::post('/teams', [AdminController::class, 'createTeam'])->name('teams.create');
    Route::delete('/teams/{team}', [AdminController::class, 'deleteTeam'])->name('teams.delete');
    Route::post('/teams/members/{registration}', [AdminController::class, 'moveMember'])->name('teams.members.move');
    // Locks and whole groups (ROADMAP-V5 A5).
    Route::post('/teams/groups', [AdminController::class, 'moveGroup'])->name('teams.groups.move');
    Route::post('/teams/{team}/lock', [AdminController::class, 'lockTeam'])->name('teams.lock');
    Route::get('/teams/{team}/deck.pdf', [AdminDeckController::class, 'pdf'])->name('teams.deck.pdf');
    Route::get('/decks.pdf', [AdminDeckController::class, 'all'])->name('decks.pdf');
    Route::get('/teams/{team}/workspace', [AdminWorkspaceController::class, 'show'])->name('teams.workspace');
    Route::get('/teams/{team}/workspace/state', [AdminWorkspaceController::class, 'state'])->name('teams.workspace.state');
    Route::get('/teams/{team}/join.svg', [AdminWorkspaceController::class, 'qr'])->name('teams.qr');
    Route::post('/teams/{team}/devices/reset', [AdminWorkspaceController::class, 'resetDevices'])->name('teams.devices.reset');
    Route::get('/results', [AdminController::class, 'results'])->name('results');
    Route::post('/results/shortlist', [AdminController::class, 'shortlist'])->name('shortlist');
    Route::get('/wall', [AdminController::class, 'wall'])->name('wall');
    Route::post('/wall/link', [AdminController::class, 'renewWallLink'])->middleware('throttle:10,1')->name('wall.link');
    Route::post('/lines/{line}/approve', [AdminController::class, 'approveLine'])->name('lines.approve');
    Route::delete('/lines/{line}', [AdminController::class, 'deleteLine'])->name('lines.delete');
    Route::get('/handover.csv', [AdminController::class, 'handover'])->middleware('confirm.password:download')->name('handover');
    Route::get('/handover.pdf', [AdminController::class, 'handoverPdf'])->middleware('confirm.password:download')->name('handover.pdf');
    Route::get('/export/lawyers-hub.zip', [AdminController::class, 'lawyersHubExport'])->middleware('confirm.password:download')->name('export.lawyers-hub');
    Route::post('/certificates/send', [AdminController::class, 'sendCertificates'])->middleware('confirm.password')->name('certificates.send');
    Route::get('/safeguarding', [AdminController::class, 'safeguarding'])->middleware('can:see-names')->name('safeguarding');
    Route::get('/audit', [AdminController::class, 'audit'])->middleware('can:see-names')->name('audit');
});

Route::middleware(['auth', 'can:judge', 'staff.verified', 'two-factor'])->group(function () {
    Route::get('/judge', [JudgeController::class, 'index'])->name('judge.index');
    Route::post('/judge/scores', [JudgeController::class, 'store'])->name('judge.store');
    Route::post('/judge/calibration', [JudgeController::class, 'calibrate'])->name('judge.calibrate');
});

Route::middleware(['auth', 'can:mentor', 'staff.verified', 'two-factor'])->group(function () {
    Route::get('/mentor', [MentorController::class, 'index'])->name('mentor.index');
    Route::post('/mentor/ratings', [MentorController::class, 'rate'])->name('mentor.rate');
    Route::post('/mentor/lines', [MentorController::class, 'line'])->name('mentor.line');
    Route::get('/mentor/teams/{team}/workspace', [MentorController::class, 'workspace'])->name('mentor.workspace');
    Route::post('/mentor/ratings/{rating}/confirm', [MentorController::class, 'confirm'])->name('mentor.confirm');
    Route::post('/mentor/bonus/{entry}/tick', [MentorController::class, 'tickBonus'])->name('mentor.bonus.tick');
    Route::post('/mentor/teams/{team}/open', [MentorController::class, 'open'])->middleware('throttle:30,1')->name('mentor.open');
    Route::post('/mentor/teams/{team}/rep', [MentorController::class, 'rep'])->middleware('throttle:30,1')->name('mentor.rep');
    Route::post('/mentor/nudge', [MentorController::class, 'nudge'])->middleware('throttle:30,1')->name('mentor.nudge');
});
