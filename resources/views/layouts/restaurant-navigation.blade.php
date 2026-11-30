@php
    $canManageService = $staff->status === 'active' && in_array($staff->role, ['admin', 'manager'], true);
@endphp

<nav class="side-links" aria-label="{{ $staff->roleLabel() }} workspace">
    @if($staff->isKitchenStaff())
        <x-restaurant-nav-link route="kitchen.dashboard" icon="dashboard">Dashboard</x-restaurant-nav-link>
        <p class="side-label">Service</p>
        <x-restaurant-nav-link route="kitchen.kds" icon="cutlery" :current="request()->routeIs('kitchen.kds', 'kitchen.orders.*')">Kitchen Display System</x-restaurant-nav-link>
    @else
    <x-restaurant-nav-link route="dashboard" icon="dashboard">Dashboard</x-restaurant-nav-link>
    <p class="side-label">Service</p>
    <x-restaurant-nav-link route="restaurant.orders" icon="plus" :parameters="['view' => 'create']" :current="request()->routeIs('restaurant.orders') && request()->query('view') === 'create'">Create Order</x-restaurant-nav-link>
    <x-restaurant-nav-link route="restaurant.orders" icon="orders" :current="request()->routeIs('restaurant.orders') && request()->query('view') !== 'create'">Order Details</x-restaurant-nav-link>
    @if($canManageService)
        <x-restaurant-nav-link route="kitchen.kds" icon="cutlery" :current="request()->routeIs('kitchen.kds', 'kitchen.orders.*')">Kitchen Display System</x-restaurant-nav-link>
    @endif
    @if($staff->status === 'active' && $staff->role === 'cashier')
        <x-restaurant-nav-link route="restaurant.tables" icon="tables">Table Management</x-restaurant-nav-link>
        <x-restaurant-nav-link route="restaurant.reports" icon="reports">My Reports</x-restaurant-nav-link>
    @endif
    @if($canManageService)
        <p class="side-label">Administration</p>
        <x-restaurant-nav-link route="restaurant.users" icon="staff">Staff Accounts</x-restaurant-nav-link>
        <x-restaurant-nav-link route="restaurant.menu" icon="menu">Menu Items</x-restaurant-nav-link>
        <x-restaurant-nav-link route="restaurant.categories" icon="categories">Menu Categories</x-restaurant-nav-link>
        <x-restaurant-nav-link route="restaurant.tables" icon="tables">Table Management</x-restaurant-nav-link>
        <x-restaurant-nav-link route="restaurant.reports" icon="reports">Reports</x-restaurant-nav-link>
        <x-restaurant-nav-link route="restaurant.order-actions" icon="check" :pending-approvals="$pendingApprovalCount ?? 0">Order Approvals</x-restaurant-nav-link>
        <x-restaurant-nav-link route="restaurant.logs" icon="activity">Activity Trail</x-restaurant-nav-link>
    @endif
    @endif
    <x-restaurant-nav-link route="profile.edit" icon="user" :current="request()->routeIs('profile.*')">My Profile</x-restaurant-nav-link>
</nav>
