<?php

use App\Http\Middleware\EnsureNamedOnSpt;
use App\Http\Middleware\EnsurePasswordLoginEnabled;
use App\Http\Middleware\PortalGuard;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Portal Audit Khusus (Riksus): batas menu per mode; lalu Audit Program, KKP, DTS, Laporan hanya untuk nama di SPT
        $middleware->web(append: [PortalGuard::class, EnsureNamedOnSpt::class]);
        // Tamu yang membuka halaman Audit Khusus diarahkan ke halaman login Riksus (bukan login Reguler)
        $middleware->redirectGuestsTo(fn (Request $request) => $request->routeIs('riksus.*') ? route('riksus.login') : route('login'));
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'password.login' => EnsurePasswordLoginEnabled::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
