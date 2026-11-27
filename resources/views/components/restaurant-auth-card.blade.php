@props(['title', 'description'])
<section class="account-auth" aria-labelledby="account-auth-title">
    <p class="account-auth-brand"><span class="brand-mark"><x-restaurant-icon name="cutlery" /></span> Restaurant Ordering System</p>
    <div class="panel account-card account-auth-card">
        <h1 id="account-auth-title">{{ $title }}</h1>
        <p>{{ $description }}</p>
        <x-restaurant-errors />
        {{ $slot }}
    </div>
</section>
