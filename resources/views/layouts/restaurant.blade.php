<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="dark" data-business-timezone="{{ \App\Services\RestaurantBusinessDay::TIMEZONE }}" data-account="{{ auth()->id() }}" data-role="{{ auth()->user()?->role }}" @auth data-session="{{ hash('sha256', session()->getId()) }}" @endauth>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    @auth
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @include('layouts.terminal-session')
        @php
            $workspaceSyncSettings = config('workspace-sync') + ['sign_in' => route('login')];
        @endphp
        <script type="application/json" id="workspace-sync-config">@json($workspaceSyncSettings)</script>
    @endauth
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('restaurant-ui/typography.css') }}">
    <link rel="stylesheet" href="{{ asset('restaurant-ui/approved.css') }}">
    <link rel="stylesheet" href="{{ asset('restaurant-ui/order-workspaces.css') }}">
    @stack('restaurant-styles')
    <script src="{{ asset('restaurant-ui/workspace.js') }}"></script>
    <script src="{{ asset('restaurant-ui/controls.js') }}" defer></script>
    @auth
        <link rel="stylesheet" href="{{ asset('restaurant-ui/notifications.css') }}">
        <script src="{{ asset('restaurant-ui/sound.js') }}" defer></script>
        <script src="{{ asset('restaurant-ui/sync.js') }}" defer></script>
        <script src="{{ asset('restaurant-ui/workspace-sync.js') }}" defer></script>
        <script src="{{ asset('restaurant-ui/notifications.js') }}" defer></script>
    @endauth
    <script src="{{ asset('restaurant-ui/preferences.js') }}" defer></script>
    @if(request()->routeIs('restaurant.orders'))
        <script src="{{ asset('restaurant-ui/order-qr-code.js') }}" defer></script>
        <script src="{{ asset('restaurant-ui/order.js') }}" defer></script>
    @endif
    @if(request()->routeIs('restaurant.orders', 'restaurant.reports', 'dashboard', 'restaurant.logs'))
        <link rel="stylesheet" href="{{ asset('restaurant-ui/receipt-print-workspace.css') }}">
        <script src="{{ asset('restaurant-ui/receipt-print-workspace.js') }}" defer></script>
    @endif
    @stack('restaurant-scripts')
</head>
<body data-view="@yield('view')" @auth
    @if($errors->any() || $errors->updatePassword->any() || $errors->deletionRequest->any() || session('deletionConflict')) data-sound-outcome="error"
    @elseif(session('success') || session('deletionFeedback') || in_array(session('status'), ['profile-updated', 'password-updated'], true)) data-sound-outcome="success" @endif
@endauth>
    <a class="skip-link" href="#workspace-content">Skip to workspace</a>
    @if(request()->routeIs('restaurant.orders', 'restaurant.reports', 'dashboard', 'restaurant.logs'))
        <noscript><p class="receipt-print-status">Enable JavaScript to print receipts from this workspace.</p></noscript>
    @endif
    @auth
        @php
            $staff = auth()->user();
            $initials = str($staff->name)->explode(' ')->filter()->take(2)
                ->map(fn ($word) => str($word)->substr(0, 1)->upper())->implode('');
        @endphp
        <div class="workspace" id="workspace">
            <aside class="sidebar" id="workspace-sidebar" aria-label="Workspace navigation">
                <a class="brand" href="{{ route($staff->isKitchenStaff() ? 'kitchen.dashboard' : 'dashboard') }}" aria-label="Restaurant Ordering System dashboard">
                    <span class="brand-mark"><x-restaurant-icon name="cutlery" :size="23" /></span>
                    <span class="brand-name">Restaurant<br>Ordering System</span>
                </a>
                @include('layouts.restaurant-navigation')
                <div class="side-footer">
                    <button class="button button-quiet side-control" type="button" data-sidebar-toggle aria-controls="workspace-sidebar" aria-expanded="true" aria-label="Collapse sidebar">
                        <x-restaurant-icon name="sidebar" /> <span class="collapse-label">Collapse sidebar</span>
                    </button>
                </div>
            </aside>
            <div class="work-area">
                <header class="workspace-header">
                    <div class="header-left">
                        <button class="button button-quiet icon-button header-drawer-trigger" type="button" data-dialog-open="mobile-nav" aria-controls="mobile-nav" aria-expanded="false" aria-label="Open navigation">
                            <x-restaurant-icon name="hamburger" :size="21" />
                        </button>
                        <span class="mobile-brand"><x-restaurant-icon name="cutlery" :size="17" /></span>
                        <nav class="breadcrumb" aria-label="Breadcrumb" @if(request()->routeIs('profile.edit')) data-profile-breadcrumb @endif>
                            <span>Workspace</span>
                            @if(request()->routeIs('profile.edit'))<a href="{{ route('profile.edit') }}#profile" hidden>My Profile</a>@endif
                            <x-restaurant-icon name="chevron-right" :size="14" />
                            <span aria-current="page">@yield('title')</span>
                        </nav>
                    </div>
                    <div class="header-tools">
                        @isset($unreadNotificationCount)
                            <button class="button button-quiet icon-button bell" type="button" popovertarget="staff-notifications" aria-label="Notifications, {{ $unreadNotificationCount }} unread">
                                <x-restaurant-icon name="bell" :size="20" />
                                <span class="bell-count" aria-hidden="true" @if(! $unreadNotificationCount) hidden @endif>{{ $unreadNotificationCount }}</span>
                            </button>
                        @endisset
                        <button class="button button-quiet header-profile" type="button" popovertarget="staff-profile" aria-label="Profile menu for {{ $staff->name }}">
                            @include('layouts.restaurant-avatar')
                            <span class="header-profile-label"><strong>{{ $staff->name }}</strong><small>{{ $staff->roleLabel() }}</small></span>
                            <span class="profile-chevron"><x-restaurant-icon name="chevron-down" :size="15" /></span>
                        </button>
                    </div>
                </header>
                <main class="workspace-content" id="workspace-content" tabindex="-1">
                    @yield('contents')
                </main>
            </div>
        </div>
        <div id="nav-tooltip" class="nav-tooltip" aria-hidden="true" hidden></div>
        @isset($notificationPreview)
            <div class="utility-popover" popover id="staff-notifications" @if(session('reopen_notifications')) data-reopen-popover @endif
                data-sync="{{ route('restaurant.notifications.sync') }}" data-read="{{ route('restaurant.notifications.read', ['id' => '00000000-0000-4000-8000-000000000000']) }}"
                data-claim="{{ route('restaurant.notifications.claim', ['id' => '00000000-0000-4000-8000-000000000000']) }}" data-sign-in="{{ route('login') }}">
                <div class="popover-heading"><div><strong>Notifications</strong> <small data-notification-count>{{ $unreadNotificationCount }} unread</small></div>
                    <form method="POST" action="{{ route('restaurant.notifications.read-all') }}" data-notification-form="all">@csrf @method('PATCH')
                        <input type="hidden" name="bell" value="1">
                        <button class="button button-quiet" type="submit" @disabled(! $unreadNotificationCount)>Mark all read</button>
                    </form>
                </div>
                <p class="notification-state" data-notification-state role="status" hidden></p>
                <ul class="notification-list" data-notification-preview @if($notificationPreview->isEmpty()) hidden @endif>
                        @foreach($notificationPreview->take(4) as $notification)
                            @include('restaurant.partials.notification', ['inBell' => true, 'destinations' => $notificationPreviewDestinations])
                        @endforeach
                </ul>
                <p class="muted notification-empty" data-notification-empty @if($notificationPreview->isNotEmpty()) hidden @endif>No notifications yet.</p>
                <div class="utility-divider"></div>
                <div class="notification-menu-actions">
                    <a class="utility-menu-button" href="{{ route('restaurant.notifications') }}"><x-restaurant-icon name="bell" /> View all notifications</a>
                    <button class="button button-quiet icon-button" type="button" data-notification-refresh aria-label="Refresh notifications" title="Refresh notifications"><x-restaurant-icon name="refresh" /></button>
                </div>
            </div>
            <div class="operational-notices" data-notification-toast-host>
                <div class="sr-only" role="status" aria-atomic="true" data-notification-announcement></div>
            </div>
            <template id="account-deletion-notification-icon"><x-restaurant-icon name="user" /></template>
        <template id="notification-icon"><x-restaurant-icon name="bell" /></template>
            <template id="notification-close-icon"><x-restaurant-icon name="x" /></template>
        @endisset
        <div class="utility-popover utility-profile" popover id="staff-profile">
            <div class="popover-heading"><strong>{{ $staff->name }}</strong><small>{{ $staff->roleLabel() }}</small></div>
            @include('layouts.restaurant-account-actions')
        </div>
        <dialog class="mobile-drawer" id="mobile-nav" aria-labelledby="mobile-nav-title">
            <div class="mobile-drawer-inner">
                <div class="drawer-topline">
                    <h2 id="mobile-nav-title">Restaurant Ordering System</h2>
                    <button class="button button-quiet icon-button" type="button" data-dialog-close aria-label="Close navigation" autofocus><x-restaurant-icon name="x" /></button>
                </div>
                <div class="drawer-profile">
                    @include('layouts.restaurant-avatar')
                    <div><p><strong>{{ $staff->name }}</strong></p><small>{{ $staff->roleLabel() }}</small></div>
                </div>
                @include('layouts.restaurant-navigation')
                <div class="drawer-account">@include('layouts.restaurant-account-actions', ['inDrawer' => true])</div>
            </div>
        </dialog>
    @else
        <main class="workspace-content guest-workspace" id="workspace-content" tabindex="-1">
            @yield('contents')
        </main>
    @endauth
    @if(session('success'))
        <div class="toast-region" role="status" data-success-toast>
            <div class="toast"><x-restaurant-icon name="check" /><strong>{{ session('success') }}</strong>
                <button class="button button-quiet icon-button" type="button" data-dismiss-toast aria-label="Dismiss message"><x-restaurant-icon name="x" /></button>
            </div>
        </div>
    @endif
</body>
</html>
