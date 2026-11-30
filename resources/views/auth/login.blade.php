@extends('layouts.restaurant')

@section('title', 'Staff sign-in')
@section('view', 'staff-sign-in')

@push('restaurant-styles')
    <link rel="stylesheet" href="{{ asset('restaurant-ui/staff-sign-in.css') }}">
@endpush

@section('contents')
    <section class="staff-sign-in" aria-labelledby="account-auth-title">
        <div class="staff-sign-in__art">
            <img class="staff-sign-in__photo" src="{{ asset('restaurant-ui/staff-sign-in-photo.png') }}" alt="" width="740" height="740" fetchpriority="high">
        </div>

        <div class="staff-sign-in__panel">
            <div class="staff-sign-in__content">
                <div class="staff-sign-in__brand">
                    <span class="staff-sign-in__mark"><x-restaurant-icon name="cutlery" :size="21" /></span>
                    <span>Restaurant Ordering System</span>
                </div>
                <header class="staff-sign-in__intro">
                    <h1 id="account-auth-title">Welcome</h1>
                    <p>Please sign in to your staff account.</p>
                </header>
                @if(session('status'))
                    <p class="staff-sign-in__status" role="status">{{ session('status') }}</p>
                @endif

                <form id="staff-auth-form" class="staff-sign-in__form" method="POST" action="{{ route('login') }}">
                    @csrf
                    <div class="staff-sign-in__fields">
                        <div class="staff-sign-in__field">
                            <label for="staff-auth-email">Email</label>
                            <input id="staff-auth-email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required
                                @if($errors->any()) autofocus @endif
                                @error('email') aria-invalid="true" aria-describedby="staff-auth-email-error" @enderror>
                            @error('email')
                                <p class="staff-sign-in__error" id="staff-auth-email-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="staff-sign-in__field">
                            <label for="staff-auth-password">Password</label>
                            <div class="staff-sign-in__password">
                                <input id="staff-auth-password" name="password" type="password" autocomplete="current-password" required
                                    @error('password') aria-invalid="true" aria-describedby="staff-auth-password-error" @enderror>
                                <button class="staff-sign-in__visibility" type="button" data-password-toggle aria-controls="staff-auth-password" aria-label="Show password" aria-pressed="false">
                                    <x-restaurant-icon name="eye" :size="16" />
                                </button>
                            </div>
                            @error('password')
                                <p class="staff-sign-in__error" id="staff-auth-password-error">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="staff-sign-in__actions">
                        <span class="staff-sign-in__remember">Use your individual staff account.</span>
                        <a href="{{ route('password.request') }}">Forgot Password</a>
                    </div>
                    <button class="staff-sign-in__submit" type="submit">Sign In</button>
                </form>
            </div>
        </div>
    </section>
@endsection
