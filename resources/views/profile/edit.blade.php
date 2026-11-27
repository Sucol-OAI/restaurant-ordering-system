@extends('layouts.restaurant')
@section('title', 'My Profile')
@section('view', 'profile')


@push('restaurant-styles')
    <link rel="stylesheet" href="{{ asset('restaurant-ui/account-deletion.css') }}">
@endpush
@push('restaurant-scripts')
    <script src="{{ asset('restaurant-ui/account-deletion.js') }}" defer></script>
@endpush

@section('contents')
@php
    $section = $errors->updatePassword->any() || $errors->deletionRequest->any() || session('deletionFeedback') || session('deletionConflict') || request()->has('deletion_page') || $selectedDeletionRequest || session('status') === 'password-updated' ? 'security' : 'profile';
    $tabs = ['profile' => 'Profile', 'security' => 'Security', 'preferences' => 'Preferences'];
@endphp
<section class="account-page">
    <header class="account-page-header"><h1>My Profile</h1><p>Manage your staff account and settings.</p></header>
    <div data-ui-tabs data-profile-tabs>
        <nav class="account-tabs" role="tablist" aria-label="Profile section">
            @foreach($tabs as $id => $name)
                <a href="#profile{{ $id === 'profile' ? '' : '/'.$id }}" role="tab" id="account-tab-{{ $id }}" aria-controls="account-panel-{{ $id }}" aria-selected="{{ $section === $id ? 'true' : 'false' }}" tabindex="{{ $section === $id ? '0' : '-1' }}">{{ $name }}</a>
            @endforeach
        </nav>
        <div id="account-panel-profile" class="account-tab-panel" role="tabpanel" aria-labelledby="account-tab-profile" tabindex="0" @if($section !== 'profile') hidden @endif>
            <div class="account-settings-grid account-profile-content">
                <section class="account-card panel">
                    <header><h2>Profile Information</h2><p>Update your name, email address, and profile photo.</p></header>
                    @if(session('status') === 'profile-updated')<p class="account-result" role="status">Profile saved.</p>@endif
                    <x-restaurant-errors />
                    <form class="account-form" action="{{ route('profile.update') }}" method="POST" enctype="multipart/form-data">
                        @csrf @method('PATCH')
                        <div class="account-photo-row">
                            <div data-photo-preview><span class="account-avatar">
                                <span>{{ Str::upper(Str::substr($user->name, 0, 1)) }}</span>
                                @if($user->profile_image_url)<img src="{{ $user->profile_image_url }}" alt="Current profile photo">@endif
                            </span></div>
                            <label class="account-field"><span>Profile photo</span><input type="file" name="profile_image" accept="image/*,.heic,.heif" data-photo-input>
                                <small class="muted">Choose an image up to 2 MB.</small>
                            </label>
                        </div>
                        <label class="account-field"><span>Name</span><input name="name" value="{{ old('name', $user->name) }}" autocomplete="name" maxlength="255" required></label>
                        <label class="account-field"><span>Email</span><input name="email" type="email" value="{{ old('email', $user->email) }}" autocomplete="username" maxlength="255" required></label>
                        <div class="account-form-actions"><button class="button button-primary" type="submit">Save Profile</button></div>
                    </form>
                    @if($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && !$user->hasVerifiedEmail())
                        <form class="account-return" method="POST" action="{{ route('verification.send') }}">
                            @csrf<button class="button button-secondary" type="submit">Resend verification email</button>
                        </form>
                    @endif
                </section>
                <aside class="account-card account-identity-card panel">
                    <header><h2>Account Information</h2></header>
                    <dl><div><dt>Staff role</dt><dd>{{ $user->roleLabel() }}</dd></div>
                        <div><dt>Account status</dt><dd><x-restaurant-status :name="$user->status" /></dd></div></dl>
                </aside>
            </div>
        </div>
        <div id="account-panel-security" class="account-tab-panel" role="tabpanel" aria-labelledby="account-tab-security" tabindex="0" @if($section !== 'security') hidden @endif>
            <div class="account-security-content">
            <section class="account-card panel">
                <header><h2>Change Password</h2><p>Use a long, random password to keep your account secure.</p></header>
                @if(session('status') === 'password-updated')<p class="account-result" role="status">Password updated.</p>@endif
                <x-restaurant-errors :bag="$errors->updatePassword" />
                <form class="account-form" method="POST" action="{{ route('password.update') }}">
                    @csrf @method('PUT')
                    <label class="account-field"><span>Current password</span><input name="current_password" type="password" autocomplete="current-password" required></label>
                    <label class="account-field"><span>New password</span><input name="password" type="password" autocomplete="new-password" aria-describedby="new-password-help" required><small class="muted" id="new-password-help">At least 8 characters.</small></label>
                    <label class="account-field"><span>Confirm Password</span><input name="password_confirmation" type="password" autocomplete="new-password" required></label>
                    <div class="account-form-actions"><button class="button button-primary" type="submit">Save Password</button></div>
                </form>
            </section>
            <div data-deletion-owner>@include('profile.deletion-requests')</div>
            </div>
        </div>
        <div id="account-panel-preferences" class="account-tab-panel" role="tabpanel" aria-labelledby="account-tab-preferences" tabindex="0" hidden>
                <form class="panel account-card account-preferences-form" data-preferences-form>
                    <fieldset class="account-pref-group">
                        <legend>Appearance</legend>
                        <p class="account-hint" id="account-theme-detail">Set an appearance for this account or override it on this device. Changes apply when you save.</p>
                        <p class="account-theme-summary" data-theme-summary>Dark theme in use · Account default</p>
                        <div class="account-pref-themes">
                            <div class="account-field">
                                <label for="account-default-theme">Account theme default</label>
                                <select id="account-default-theme" name="accountTheme" aria-describedby="account-theme-detail">
                                    <option value="dark">Dark</option><option value="light">Light</option>
                                </select>
                            </div>
                            <div class="account-field">
                                <label for="account-device-theme">Theme on this device</label>
                                <select id="account-device-theme" name="deviceTheme" aria-describedby="account-theme-detail">
                                    <option value="">Use account default</option><option value="dark">Dark</option><option value="light">Light</option>
                                </select>
                            </div>
                        </div>
                    </fieldset>
                    <fieldset class="account-pref-group account-pref-notifications">
                        <legend>Notification toasts</legend>
                        <p class="account-hint">Choose which updates show a brief message. Important alerts still appear.</p>
                        <label class="account-pref-choice"><input type="checkbox" name="orderToasts" checked><span><strong>Orders and payments</strong><small>Order updates and payment confirmations.</small></span></label>
                        <label class="account-pref-choice"><input type="checkbox" name="toasts" checked><span><strong>Workspace activity</strong><small>Account and workspace updates.</small></span></label>
                    </fieldset>
                    <fieldset class="account-pref-group account-pref-notifications account-pref-sounds">
                        <legend>Sounds</legend>
                        <div class="account-sound-groups">
                            <div role="group" aria-labelledby="interface-sound-label">
                                <label class="account-pref-choice">
                                    <input type="checkbox" role="switch" name="interfaceSound" checked>
                                    <span><strong id="interface-sound-label">Enable interface sounds</strong><small>Quiet feedback for controls and actions.</small></span>
                                </label>
                                <div class="account-sound-volume">
                                    <div><label for="account-interface-volume">Interface volume</label><output for="account-interface-volume" data-sound-volume="interfaceVolume">50%</output></div>
                                    <input id="account-interface-volume" name="interfaceVolume" type="range" min="0" max="100" step="1" value="50" aria-valuetext="50%">
                                </div>
                            </div>
                            <div role="group" aria-labelledby="notification-sound-label">
                                <label class="account-pref-choice">
                                    <input type="checkbox" role="switch" name="sound" aria-describedby="notification-sound-state">
                                    <span><strong id="notification-sound-label">Enable notification sounds</strong><small id="notification-sound-state" data-sound-state role="status">Off</small></span>
                                </label>
                                <div class="account-sound-volume">
                                    <div><label for="account-notification-volume">Notification volume</label><output for="account-notification-volume" data-sound-volume="notificationVolume">50%</output></div>
                                    <input id="account-notification-volume" name="notificationVolume" type="range" min="0" max="100" step="1" value="50" aria-valuetext="50%" disabled>
                                </div>
                            </div>
                        </div>
                        <p class="account-hint">Test Sound uses the selected sound’s volume. Changes apply immediately to this account on this device.</p>
                        <div class="account-sound-controls">
                            <label class="account-field">Sample sound<select name="soundSample">
                                <option value="click">Interface click</option>
                                <option value="success">Success confirmation</option>
                                <option value="error">Error feedback</option>
                                <option value="eligible">Kitchen eligibility</option>
                                <option value="ready">Cashier handoff</option>
                                <option value="cancellation">Preparing cancellation</option>
                            </select></label>
                            <button class="button button-secondary" type="button" data-test-sound aria-describedby="account-sound-feedback"><x-restaurant-icon name="volume" /> Test Sound</button>
                        </div>
                        <p class="account-hint account-sound-feedback" id="account-sound-feedback" data-sound-feedback role="status"></p>
                    </fieldset>
                    <div class="account-form-actions">
                        <button class="button button-primary" type="submit">Save Preferences</button>
                        <button class="button button-secondary" type="button" data-discard-preferences disabled>Discard changes</button>
                        <p class="account-result" role="status" data-preferences-feedback hidden></p>
                    </div>
                </form>
        </div>
    </div>
</section>
@endsection
