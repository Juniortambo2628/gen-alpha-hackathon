<?php

use App\Http\Middleware\ConfirmPassword;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireTwoFactor;
use App\Http\Middleware\RequireVerifiedEmail;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            \App\Http\Middleware\CurrentEvent::class, // first: everything after it may ask which event (DECISIONS 118)
            \App\Http\Middleware\BlockDisabledStaff::class,
            SetLocale::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            SecurityHeaders::class,
        ]);
        $middleware->alias(['throttle' => \App\Http\Middleware\ThrottlePerRoute::class, 'confirm.password' => ConfirmPassword::class, 'two-factor' => RequireTwoFactor::class, 'staff.verified' => RequireVerifiedEmail::class]);
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo(fn ($request) => route($request->user()->homeRoute()));
        $middleware->validateCsrfTokens(except: ['_deploy/*', 'paystack/webhook']);
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
