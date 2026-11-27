<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureUserHasRole::class,
        ]);

        // Keluarkan otomatis user yang akunnya dinonaktifkan (berlaku di semua route web).
        // AuthenticateSession: sesi ditolak bila hash password berubah (dipakai fitur
        // "Keluar dari perangkat lain" / Auth::logoutOtherDevices dan ganti password).
        $middleware->web(append: [
            \App\Http\Middleware\EnsureUserIsActive::class,
            \Illuminate\Session\Middleware\AuthenticateSession::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
