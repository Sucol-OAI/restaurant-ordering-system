@extends('layouts.restaurant')
@section('title', 'My Profile')

@section('contents')
<section class="account-page">
    <header class="account-page-header"><h1>My Profile</h1><p>Staff account summary</p></header>
    <section class="account-card panel account-legacy-identity">
        <span class="account-avatar" aria-hidden="true">{{ Str::upper(Str::substr($user->name, 0, 1)) }}
            @if($user->profile_image_url)<img src="{{ $user->profile_image_url }}" alt="">@endif
        </span>
        <div><h2>{{ $user->name }}</h2><span class="status">{{ $user->roleLabel() }}</span></div>
        <div><a class="button button-primary" href="{{ route('profile.edit') }}">Edit profile</a></div>
    </section>
    <section class="account-card panel account-legacy-reference"><h2>Account Information</h2><dl class="ov-info-list">
        <div><dt>Email</dt><dd>{{ $user->email }}</dd></div><div><dt>Role</dt><dd>{{ $user->roleLabel() }}</dd></div><div><dt>Status</dt><dd><x-restaurant-status :name="$user->status" /></dd></div>
    </dl></section>
</section>
@endsection
