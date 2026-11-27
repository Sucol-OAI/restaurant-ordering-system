@extends('layouts.restaurant')
@section('title', 'Confirm password')
@section('contents')
<x-restaurant-auth-card title="Confirm Password" description="Confirm your password before continuing.">
    <form id="staff-auth-form" class="account-form" method="POST" action="{{ route('password.confirm') }}">
        @csrf
        <label class="account-field"><span>Password</span><input name="password" type="password" autocomplete="current-password" autofocus required></label>
        <button class="button button-primary" type="submit">Confirm</button>
    </form>
    <p class="account-return"><a href="{{ route('profile.edit') }}">Back to My Profile</a></p>
</x-restaurant-auth-card>
@endsection
