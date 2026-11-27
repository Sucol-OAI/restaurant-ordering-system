<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveStaff
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->isActiveStaff()) {
            Auth::logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(403, 'This staff account is inactive or unauthorized.');
        }

        if ($user && $request->hasHeader('X-Workspace-Account')) {
            abort_unless((string) $user->id === $request->header('X-Workspace-Account') &&
                $user->role === $request->header('X-Workspace-Role') &&
                (! $request->hasHeader('X-Workspace-Session') ||
                    hash_equals(hash('sha256', $request->session()->getId()), $request->header('X-Workspace-Session'))),
                403, 'The staff workspace has changed.');
        }

        return $next($request);
    }
}
