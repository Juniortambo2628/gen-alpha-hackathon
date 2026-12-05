<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\LiveController as AdminLiveController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ConsentController;
use App\Http\Controllers\DeployController;
use App\Http\Controllers\JudgeController;
use App\Http\Controllers\LiveController;
use App\Http\Controllers\MentorController;
use App\Http\Controllers\PassController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\WallController;
use Illuminate\Support\Facades\Route;

// Public site
Route::get('/', [PublicController::class, 'home'])->name('home');
Route::get('/how-it-works', [PublicController::class, 'how'])->name('how');
Route::get('/parents', [PublicController::class, 'parents'])->name('parents');
Route::get('/register', [PublicController::class, 'register'])->name('register');
Route::post('/register', [RegistrationController::class, 'store'])->middleware('throttle:10,1')->name('register.store');
Route::get('/register/sent', [RegistrationController::class, 'sent'])->name('register.sent');

// Guardian consent (single-use signed token) and passes
Route::get('/consent/declined', [ConsentController::class, 'declined'])->name('consent.declined');
Route::get('/consent/{token}', [ConsentController::class, 'show'])->name('consent.show');
Route::post('/consent/{token}', [ConsentController::class, 'store'])->middleware('throttle:10,1')->name('consent.store');
Route::get('/pass/{token}', [PassController::class, 'show'])->name('pass.show');
Route::get('/pass/{token}/qr.svg', [PassController::class, 'qr'])->name('pass.qr');
Route::get('/pass/{token}/certificate.pdf', [PassController::class, 'certificate'])->middleware('throttle:20,1')->name('pass.certificate');

// Live wall: no login, unguessable token
Route::get('/wall/{token}', [WallController::class, 'show'])->name('wall.show');
Route::get('/wall/{token}/data', [WallController::class, 'data'])->name('wall.data');

// Shared run-of-show clock: polled by every screen, so no session or cookies.
Route::get('/live/state', [LiveController::class, 'state'])->withoutMiddleware([
    \Illuminate\Cookie\Middleware\EncryptCookies::class,
    \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    \App\Http\Middleware\HandleInertiaRequests::class,
])->name('live.state');

Route::post('/_deploy/opcache-reset', [DeployController::class, 'opcacheReset']);

// Auth
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:20,1');
});
Route::post('/logout', [AuthController::class, 'destroy'])->middleware('auth')->name('logout');

// Organiser dashboard
Route::middleware(['auth', 'can:organise'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminController::class, 'overview'])->name('overview');
    Route::get('/registrations', [AdminController::class, 'registrations'])->name('registrations');
    Route::get('/registrations/export', [AdminController::class, 'export'])->name('export');
    Route::post('/registrations/resend-all', [AdminController::class, 'resendAll'])->name('resend-all');
    Route::post('/registrations/{registration}/resend', [AdminController::class, 'resend'])->name('resend');
    Route::post('/registrations/{registration}/clear', [AdminController::class, 'clear'])->name('clear');
    Route::post('/registrations/{registration}/withdraw', [AdminController::class, 'withdraw'])->name('withdraw');
    Route::get('/messages', [AdminController::class, 'messages'])->name('messages');
    Route::get('/settings', [SettingsController::class, 'edit'])->name('settings');
    Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::get('/live', [AdminLiveController::class, 'show'])->name('live');
    Route::post('/live/{action}', [AdminLiveController::class, 'control'])->name('live.control');
    Route::get('/briefing', [AdminController::class, 'briefing'])->name('briefing');
    Route::post('/briefing/remind', [AdminController::class, 'briefingSend'])->middleware('throttle:6,1')->name('briefing.remind');
    Route::get('/check-in', [AdminController::class, 'checkin'])->name('checkin');
    Route::post('/check-in', [AdminController::class, 'checkinStore'])->name('checkin.store');
    Route::get('/check-in/sheet.pdf', [AdminController::class, 'checkinSheet'])->name('checkin.sheet');
    Route::get('/teams', [AdminController::class, 'teams'])->name('teams');
    Route::post('/teams/draw', [AdminController::class, 'draw'])->name('teams.draw');
    Route::get('/results', [AdminController::class, 'results'])->name('results');
    Route::get('/wall', [AdminController::class, 'wall'])->name('wall');
    Route::post('/lines/{line}/approve', [AdminController::class, 'approveLine'])->name('lines.approve');
    Route::delete('/lines/{line}', [AdminController::class, 'deleteLine'])->name('lines.delete');
    Route::get('/handover.csv', [AdminController::class, 'handover'])->name('handover');
    Route::get('/handover.pdf', [AdminController::class, 'handoverPdf'])->name('handover.pdf');
    Route::get('/export/lawyers-hub.zip', [AdminController::class, 'lawyersHubExport'])->name('export.lawyers-hub');
    Route::post('/certificates/send', [AdminController::class, 'sendCertificates'])->name('certificates.send');
    Route::get('/safeguarding', [AdminController::class, 'safeguarding'])->middleware('can:see-names')->name('safeguarding');
});

Route::middleware(['auth', 'can:judge'])->group(function () {
    Route::get('/judge', [JudgeController::class, 'index'])->name('judge.index');
    Route::post('/judge/scores', [JudgeController::class, 'store'])->name('judge.store');
});

Route::middleware(['auth', 'can:mentor'])->group(function () {
    Route::get('/mentor', [MentorController::class, 'index'])->name('mentor.index');
    Route::post('/mentor/ratings', [MentorController::class, 'rate'])->name('mentor.rate');
    Route::post('/mentor/lines', [MentorController::class, 'line'])->name('mentor.line');
});
