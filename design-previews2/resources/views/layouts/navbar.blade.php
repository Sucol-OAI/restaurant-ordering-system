@php($currentUser = auth()->user())

<nav class="main-header">
    <div class="main-header-container flex items-center justify-between gap-3 px-4">
        <div class="flex items-center gap-2">
            <button type="button" class="sidemenu-toggle ti-btn ti-btn-secondary lg:hidden" aria-controls="sidebar" aria-label="Toggle navigation">
                Menu
            </button>
            <a href="{{ route('dashboard') }}" class="font-bold">
                <span class="hidden sm:inline">Restaurant Ordering & Management</span>
                <span class="sm:hidden">Restaurant POS</span>
            </a>
        </div>

        <div class="flex items-center gap-3">
            <a href="{{ route('profile.edit') }}" class="flex items-center gap-2" aria-label="Edit profile for {{ $currentUser->name }}">
                <span class="avatar avatar-sm avatar-rounded bg-primary/10 text-primary">
                    @if ($currentUser->profile_image_url)
                        <img src="{{ $currentUser->profile_image_url }}" alt="" class="object-cover">
                    @else
                        {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($currentUser->name, 0, 1)) }}
                    @endif
                </span>
                <span class="hidden sm:inline">{{ $currentUser->name }} ({{ ucfirst($currentUser->role) }})</span>
            </a>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="ti-btn ti-btn-danger-full">Logout</button>
            </form>
        </div>
    </div>
</nav>
