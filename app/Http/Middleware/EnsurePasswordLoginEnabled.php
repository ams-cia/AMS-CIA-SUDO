<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rute login, lupa password, dan reset password dengan email & password hanya berfungsi
 * bila login darurat diaktifkan (AUTH_PASSWORD_LOGIN=true); login utama memakai akun Microsoft.
 */
class EnsurePasswordLoginEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('auth.password_login'), 404);

        return $next($request);
    }
}
