<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $intended = $request->session()->pull('url.intended');
        if ($request->user()->isKitchenStaff()) {
            return redirect()->route('kitchen.dashboard');
        }

        if (is_string($intended) && str_starts_with($intended, $request->getSchemeAndHttpHost().'/')) {
            $path = substr($intended, strlen($request->getSchemeAndHttpHost()));
            if (! str_starts_with($path, '//') && ! str_contains($path, '\\')) {
                try {
                    $route = Route::getRoutes()->match(Request::create($intended, 'GET'));
                    foreach ($route->gatherMiddleware() as $middleware) {
                        if (str_starts_with($middleware, 'role:') && ! in_array($request->user()->role, explode(',', substr($middleware, 5)), true)) {
                            return redirect()->route('dashboard');
                        }
                    }

                    return redirect()->to($intended);
                } catch (HttpExceptionInterface) {
                    // An expired intended page should return the staff member to the dashboard.
                }
            }
        }

        return redirect()->route('dashboard');
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
