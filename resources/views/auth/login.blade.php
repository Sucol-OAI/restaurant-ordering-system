@extends('layouts.restaurant')

@section('title', 'Staff sign-in')

@section('contents')
    <section class="stage-signin" aria-labelledby="account-auth-title">
        <div class="stage-signin-brand">
            <div class="stage-signin-brand-copy">
                <span class="brand-mark"><x-restaurant-icon name="cutlery" :size="24" /></span>
                <p class="stage-signin-name">Restaurant Ordering System</p>
                <p class="stage-signin-welcome">Welcome to your restaurant workspace.</p>
            </div>
            <img class="stage-signin-photo" src="{{ asset('restaurant-ui/sign-in.webp') }}" alt="" decoding="async">
        </div>
        <div class="stage-signin-side">
            <div class="stage-signin-form">
                <button class="button button-secondary icon-button stage-theme-button" type="button" data-theme-toggle aria-label="Switch to light theme">
                    <x-restaurant-icon name="sun" />
                </button>
                <h1 id="account-auth-title">Staff sign-in</h1>
                <p class="stage-signin-intro">Enter your staff email and password to continue.</p>
                @if(session('status'))<p class="account-result" role="status">{{ session('status') }}</p>@endif
                <form id="staff-auth-form" class="account-form" method="POST" action="{{ route('login') }}">
                    @csrf
                    <label class="account-field" for="staff-auth-email">
                        <span>Email</span>
                        <input id="staff-auth-email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required
                            @if($errors->any()) autofocus @endif
                            @error('email') aria-invalid="true" aria-describedby="staff-auth-email-error" @enderror>
                        @error('email')<span class="mod-field-error" id="staff-auth-email-error">{{ $message }}</span>@enderror
                    </label>
                    <div class="stage-password-field">
                        <label class="account-field" for="staff-auth-password">
                            <span>Password</span>
                            <input id="staff-auth-password" name="password" type="password" autocomplete="current-password" required
                                @error('password') aria-invalid="true" aria-describedby="staff-auth-password-error" @enderror>
                            @error('password')<span class="mod-field-error" id="staff-auth-password-error">{{ $message }}</span>@enderror
                        </label>
                        <button class="button button-quiet stage-password-toggle" type="button" data-password-toggle aria-controls="staff-auth-password" aria-label="Show password" aria-pressed="false">
                            <x-restaurant-icon name="eye" />
                        </button>
                    </div>
                    <div class="account-login-options">
                        <label><input type="checkbox" name="remember" @checked(old('remember'))> Remember me</label>
                        <a href="{{ route('password.request') }}">Forgot your password?</a>
                    </div>
                    <button class="button button-primary" type="submit">Sign In</button>
                </form>
            </div>
        </div>
    </section>
@endsection
