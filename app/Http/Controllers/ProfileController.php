<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Services\ImageUploadService;
use App\Services\StaffAccountAccess;
use App\Services\WorkspaceRevisionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    private const IMAGE_DIRECTORY = 'profile-images';

    public function edit(Request $request, StaffAccountAccess $access, WorkspaceRevisionService $revisions): View|JsonResponse
    {
        if ($request->header('X-Workspace-Scope') === 'deletion-profile') {
            return $revisions->fragment($request, StaffAccountAccess::REVISION,
                fn (): string => view('profile.deletion-requests', $this->deletionData($request, $access))->render());
        }

        return view('profile.edit', $this->deletionData($request, $access));
    }

    private function deletionData(Request $request, StaffAccountAccess $access): array
    {
        $user = $request->user();
        $deletionRequests = $user->deletionRequests()->latest('id')->paginate(8, pageName: 'deletion_page');
        $latestDeletionRequest = $user->deletionRequests()->latest('id')->first();
        $selectedDeletionRequest = $request->has('deletion_request')
            ? $user->deletionRequests()->findOrFail($request->integer('deletion_request'))
            : null;

        return [
            'user' => $user,
            'deletionRequests' => $deletionRequests,
            'latestDeletionRequest' => $latestDeletionRequest,
            'selectedDeletionRequest' => $selectedDeletionRequest,
            'canRequestDeletion' => ! $access->protectsLastAdmin($user),
        ];
    }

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

    public function myProfile(): RedirectResponse
    {
        return Redirect::route('profile.edit');
    }
}
