<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Supports comma-separated and variadic roles, e.g. `role:admin,chair`.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = Auth::user();

        if (! $user) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return redirect()->route('login');
        }

        if (! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Account is deactivated.'], 403);
            }

            return redirect()->route('login')->with('error', 'Your account has been deactivated. Please contact the REO Secretariat.');
        }

        $allowedRoles = [];
        foreach ($roles as $roleGroup) {
            foreach (explode(',', $roleGroup) as $single) {
                $normalized = strtolower(trim($single));
                if ($normalized !== '') {
                    $allowedRoles[] = $normalized;
                }
            }
        }

        $currentRole = $user->role instanceof UserRole ? $user->role->value : strtolower((string) $user->role);

        if (! in_array($currentRole, $allowedRoles, true)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Forbidden: insufficient role permissions.'], 403);
            }

            abort(403, 'Unauthorized access.');
        }

        return $next($request);
    }
}
