<?php

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\CustomerMiddleware;
use App\Http\Middleware\GuestModeMiddleware;
use App\Http\Middleware\IsAdmin;
use App\Http\Middleware\RequireTableSession;
use App\Http\Middleware\RestoreGuestMiddleware;
use App\Http\Middleware\RestrictToLocalNetwork;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;


return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        if ($trustedProxies = env('TRUSTED_PROXIES')) {
            $proxies = $trustedProxies === '*'
                ? '*'
                : array_map('trim', explode(',', $trustedProxies));

            $middleware->trustProxies(at: $proxies);
        }

        $middleware->web(append: [
            RestoreGuestMiddleware::class,
        ]);

        // Webhook Midtrans dipanggil dari server Midtrans (bukan browser),
        // jadi tidak membawa token CSRF. Keamanan dijamin verifikasi
        // signature_key SHA512 di dalam controller.
        $middleware->validateCsrfTokens(except: [
            'webhooks/midtrans',
        ]);

        $middleware->alias([
            'customer' => CustomerMiddleware::class,
            'admin.staff' => AdminMiddleware::class,
            'is.admin' => IsAdmin::class,
            'guest.mode' => GuestModeMiddleware::class,
            'restore.guest' => RestoreGuestMiddleware::class,
            'local.network' => RestrictToLocalNetwork::class,
            'require.table' => RequireTableSession::class,
             'session.timeout' => \App\Http\Middleware\SessionTimeout::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
