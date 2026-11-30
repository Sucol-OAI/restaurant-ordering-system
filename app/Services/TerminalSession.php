<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class TerminalSession
{
    public static function idleSeconds(): int
    {
        return max(30, config('session.pos_idle_seconds'));
    }

    public static function start(Request $request): void
    {
        $request->session()->put('pos.identity', self::identity($request));
        self::touch($request);
    }

    public static function touch(Request $request): void
    {
        if ($request->session()->has(Auth::guard('web')->getName())) {
            Cache::put(self::key($request).':activity', now()->timestamp, now()->addSeconds(self::idleSeconds() + 1));
        }
    }

    public static function expired(Request $request): bool
    {
        if (! $request->session()->has(Auth::guard('web')->getName())) {
            return false;
        }

        $identity = $request->session()->get('pos.identity');
        $lastActivity = Cache::get(self::key($request).':activity');

        return Cache::has(self::key($request).':revoked')
            || ! is_string($identity) || ! hash_equals($identity, self::identity($request))
            || ! is_int($lastActivity) || now()->timestamp - $lastActivity >= self::idleSeconds();
    }

    public static function rotate(Request $request): void
    {
        self::revoke($request);
        $request->session()->regenerate(true);
        self::start($request);
    }

    private static function revoke(Request $request): void
    {
        $key = self::key($request);
        Cache::put($key.':revoked', true, now()->addMinutes(max(config('session.lifetime'), 15)));
        Cache::forget($key.':activity');
    }

    public static function end(Request $request): void
    {
        self::revoke($request);
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    private static function key(Request $request): string
    {
        return 'pos:'.hash('sha256', $request->session()->getId());
    }

    private static function identity(Request $request): string
    {
        $user = $request->user();

        return hash('sha256', implode('|', [$user->id, $user->role, $user->getAuthPassword(), $user->getRememberToken() ?? '']));
    }
}
