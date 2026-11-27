@extends('layouts.restaurant')
@section('title', 'Reset password')
@section('contents')
<x-restaurant-auth-card title="Reset Password" description="Choose a new password for your staff account.">
    @unless($errors->first('email') === __('passwords.token'))
        <form id="staff-auth-form" class="account-form" method="POST" action="{{ route('password.store') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $request->route('token') }}">
            <label class="account-field"><span>Email</span><input name="email" type="email" value="{{ old('email', $request->email) }}" autocomplete="username" autofocus required></label>
            <label class="account-field"><span>New password</span><input name="password" type="password" autocomplete="new-password" required></label>
            <label class="account-field"><span>Confirm new password</span><input name="password_confirmation" type="password" autocomplete="new-password" required></label>
            <button class="button button-primary" type="submit">Reset password</button>
        </form>
    @endunless
    @if($errors->has('email'))<p class="account-return"><a href="{{ route('password.request') }}">Request a new reset link</a></p>@endif
    <p class="account-return"><a href="{{ route('login') }}">Back to Log In</a></p>
</x-restaurant-auth-card>
@endsection
