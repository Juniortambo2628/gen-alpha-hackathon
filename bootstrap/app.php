<?php

use App\Http\Middleware\BlockDisabledStaff;
use App\Http\Middleware\ConfirmPassword;
use App\Http\Middleware\CurrentEvent;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\KnownHost;
use App\Http\Middleware\RegistrationOpen;
use App\Http\Middleware\RequireTwoFactor;
use App\Http\Middleware\RequireVerifiedEmail;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\ThrottlePerRoute;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            KnownHost::class, // before anything builds a link
            CurrentEvent::class, // everything after it may ask which event (DECISIONS 118)
            BlockDisabledStaff::class,
            SetLocale::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            SecurityHeaders::class,
        ]);
        $middleware->alias(['throttle' => ThrottlePerRoute::class, 'confirm.password' => ConfirmPassword::class, 'two-factor' => RequireTwoFactor::class, 'staff.verified' => RequireVerifiedEmail::class, 'registration.open' => RegistrationOpen::class]);
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo(fn ($request) => route($request->user()->homeRoute()));
        $middleware->preventRequestForgery(except: ['_deploy/*', 'paystack/webhook']);
        // Who is asking, and whether it was https. Never the address: anyone can send X-Forwarded-Host, and links
        // are built from it (DECISIONS 133). The Host header the web server passes on is enough.
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
