<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    /**
     * Route names exempt from the mandatory password change redirect.
     *
     * @var list<string>
     */
    private const EXEMPT_ROUTES = [
        'password.change',
        'password.change.form',
        'password.change.store',
        'password.change.update',
        'logout',
        'health',
        'api.csrf-token',
        'api.csrf_token',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user || ! $user->require_password_change) {
            return $next($request);
        }

        if ($request->routeIs(self::EXEMPT_ROUTES)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'You must change your temporary password before continuing.',
                'require_password_change' => true,
            ], 403);
        }

        $targetRoute = Route::has('password.change')
            ? route('password.change')
            : (Route::has('password.change.form') ? route('password.change.form') : '/change-password');

        return redirect($targetRoute)
            ->with('warning', 'For security, please set a new permanent password before accessing the portal.');
    }
}
