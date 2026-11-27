<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class PasswordResetLinkController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate(['email' => ['required', 'email', 'max:255']]);

        try {
            Password::sendResetLink([
                'email' => $validated['email'],
                'status' => 'active',
                'role' => array_keys(User::ROLE_LABELS),
            ]);
        } catch (TransportExceptionInterface) {
            Log::warning('Public password reset email could not be sent.');
        }

        return back()->with('status', 'If an eligible staff account matches that email, a password reset link will be sent.');
    }
}
