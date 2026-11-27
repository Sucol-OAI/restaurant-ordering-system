@extends('layouts.restaurant')
@section('title', 'Verify email')
@section('contents')
<x-restaurant-auth-card title="Verify Email" :description="'Verify the staff email address '.auth()->user()->email.' through its email link.'">
    @if(session('status') === 'verification-link-sent')<p class="account-result" role="status">A new verification link has been sent.</p>@endif
    <div class="account-verify-actions">
        <form method="POST" action="{{ route('verification.send') }}">@csrf
            <button class="button button-primary" type="submit">Resend Verification Email</button>
        </form>
        <form method="POST" action="{{ route('logout') }}">@csrf
            <button class="button button-secondary" type="submit">Log Out</button>
        </form>
    </div>
    <p class="account-return"><a href="{{ route('profile.edit') }}">Back to My Profile</a></p>
</x-restaurant-auth-card>
@endsection
