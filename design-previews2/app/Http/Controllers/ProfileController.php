<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Services\ImageUploadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    private const IMAGE_DIRECTORY = 'profile-images';

    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request, ImageUploadService $images): RedirectResponse
    {
        $user = $request->user();
        $attributes = $request->safe()->except('profile_image');

        $email = $attributes['email'] ?? null;
        if ($email === $user->email) {
            unset($attributes['email']);
        } elseif ($email !== null) {
            $attributes['email_verified_at'] = null;
        }

        $images->save($user, $attributes, $request->file('profile_image'), 'profile_image_path', self::IMAGE_DIRECTORY);

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request, ImageUploadService $images): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $connection = $user->getConnection();
        $connection->transaction(function () use ($connection, $images, $user): void {
            $account = $user->newQuery()->lockForUpdate()->findOrFail($user->getKey());

            if ($account->delete()) {
                $connection->afterCommit(fn () => $images->delete($account->profile_image_path, self::IMAGE_DIRECTORY));
            }
        });

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }

    public function myProfile(Request $request): View
    {
        return view('profile.myProfile', [
            'user' => $request->user(),
        ]);
    }
}
