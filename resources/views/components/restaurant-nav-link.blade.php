@props(['route', 'icon', 'parameters' => [], 'current' => null, 'pendingApprovals' => null])
@php($current ??= request()->routeIs($route))

<a class="side-link" href="{{ route($route, $parameters) }}" aria-label="{{ trim($slot->toHtml()) }}{{ $pendingApprovals ? ', '.$pendingApprovals.' pending' : '' }}" @if($current) aria-current="page" @endif>
    <x-restaurant-icon :name="$icon" :active="$current && in_array($icon, ['dashboard', 'plus', 'orders', 'menu', 'staff', 'categories', 'tables', 'reports', 'activity'], true)" />
    <span>{{ $slot }}</span>
    @if($pendingApprovals !== null)<span class="approval-nav-count" data-pending-approvals aria-hidden="true" @if(!$pendingApprovals) hidden @endif>{{ $pendingApprovals }}</span>@endif
    @if($current)<span class="nav-state" aria-hidden="true"></span>@endif
</a>
