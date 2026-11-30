<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\TerminalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): Response
    {
        return response()->view('auth.login')->header('Cache-Control', 'private, no-store');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();
        TerminalSession::start($request);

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
        TerminalSession::end($request);

        return $request->input('terminal') === 'lock' ? redirect()->route('login') : redirect('/');
    }

    public function status(): Response
    {
        return response()->noContent();
    }

    public function activity(Request $request): Response
    {
        TerminalSession::touch($request);

        return response()->noContent();
    }
}
