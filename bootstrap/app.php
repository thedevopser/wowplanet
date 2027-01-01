<?php

use App\Application\Expansion\ReclassificationAnnouncement;
use App\Http\Exceptions\RenderTooManyRequests;
use App\Http\Localization\AppLocale;
use App\Http\Middleware\EnsureIsAdmin;
use App\Http\Middleware\EnsureOwnsCharacter;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RecordVisitDay;
use App\Http\Middleware\RedirectTrailingSlash;
use App\Http\Middleware\RestoreRememberedLogin;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Theme\ThemeChoice;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The container is reachable through Traefik only: without trusting it, every visitor
        // shares Traefik's address, and the per-IP rate limiters count the whole site at once.
        $middleware->trustProxies(
            at: '*',
            headers: SymfonyRequest::HEADER_X_FORWARDED_FOR | SymfonyRequest::HEADER_X_FORWARDED_PORT | SymfonyRequest::HEADER_X_FORWARDED_PROTO,
        );
        $middleware->append(SecurityHeaders::class);
        $middleware->append(RedirectTrailingSlash::class);
        $middleware->encryptCookies(except: [
            ThemeChoice::COOKIE,
            AppLocale::COOKIE,
            ReclassificationAnnouncement::COOKIE,
        ]);
        $middleware->web(prepend: [
            SetLocale::class,
        ], append: [
            RestoreRememberedLogin::class,
            RecordVisitDay::class,
            HandleInertiaRequests::class,
        ]);
        $middleware->api(prepend: [
            SetLocale::class,
            EncryptCookies::class,
            StartSession::class,
            RestoreRememberedLogin::class,
        ]);
        $middleware->alias([
            'admin' => EnsureIsAdmin::class,
            'character.owner' => EnsureOwnsCharacter::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(new RenderTooManyRequests);
    })->create();
