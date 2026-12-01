<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends the session of a user who was deactivated or soft-deleted after
 * logging in. `is_active` is otherwise only checked at login time.
 * No-op for guests.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        $user = $guard->user();

        if (! $user || ! $this->isBlocked($user)) {
            return $next($request);
        }

        $guard->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $message = 'Your account is inactive. Please contact the administrator.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 401);
        }

        return redirect()->route('login')->withErrors(['login' => $message]);
    }

    private function isBlocked(object $user): bool
    {
        if (method_exists($user, 'trashed') && $user->trashed()) {
            return true;
        }

        // Only an explicit false blocks: a missing attribute (column not yet
        // migrated) must not lock everyone out.
        return $user->getAttribute('is_active') !== null && ! $user->is_active;
    }
}
