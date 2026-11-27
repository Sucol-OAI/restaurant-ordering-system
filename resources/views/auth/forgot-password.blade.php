@extends('layouts.restaurant')
@section('title', 'Forgot password')
@section('contents')
<x-restaurant-auth-card title="Forgot your password?" description="Enter the email address associated with your staff account.">
    @if(session('status'))<p class="account-result" role="status">{{ session('status') }}</p>@endif
    <form id="staff-auth-form" class="account-form" method="POST" action="{{ route('password.email') }}">
        @csrf
        <label class="account-field"><span>Email</span><input name="email" type="email" value="{{ old('email') }}" autocomplete="username" autofocus required></label>
        <button class="button button-primary" type="submit">Email Password Reset Link</button>
    </form>
    <p class="account-return"><a href="{{ route('login') }}">Back to Log In</a></p>
</x-restaurant-auth-card>
@endsection
