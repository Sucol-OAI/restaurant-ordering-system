<?php

namespace App\Http\Middleware;

use App\Services\TerminalSession;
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
            TerminalSession::end($request);
            abort(403, 'This staff account is inactive or unauthorized.');
        }

        if ($user && (Auth::guard('web')->viaRemember() || TerminalSession::expired($request))) {
            TerminalSession::end($request);

            return ($request->expectsJson()
                ? response()->json(['message' => 'This terminal is locked. Sign in again.'], 401)
                : redirect()->route('login')->with('status', 'This terminal was locked. Sign in again.'))
                ->header('Cache-Control', 'private, no-store');
        }

        if ($user && $request->hasHeader('X-Workspace-Account')) {
            abort_unless((string) $user->id === $request->header('X-Workspace-Account') &&
                $user->role === $request->header('X-Workspace-Role') &&
                (! $request->hasHeader('X-Workspace-Session') ||
                    hash_equals(hash('sha256', $request->session()->getId()), $request->header('X-Workspace-Session'))),
                403, 'The staff workspace has changed.');
        }

        if ($user && ! $request->hasHeader('X-Workspace-Account') && ! $request->routeIs(
            'terminal.status', 'terminal.activity', 'workspace.*', 'restaurant.notifications.sync',
            'restaurant.notifications.claim', 'account-deletion.state', 'kitchen.orders.index',
        )) {
            TerminalSession::touch($request);
        }

        $response = $next($request);
        if ($user) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }
}
