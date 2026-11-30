@extends('layouts.restaurant')
@section('title', 'Activity Trail')
@push('restaurant-styles')
    <link rel="stylesheet" href="{{ asset('restaurant-ui/report-workspaces.css') }}">
@endpush

@section('contents')
@php
    $activityActions = \App\Models\ActivityLog::ACTION_DETAILS;
    $roleNote = 'Role shows the role recorded when the action was taken, when available.';
    $description = auth()->user()->isAdmin()
        ? 'Review recorded staff actions.'
        : 'Review order, payment, and table activity.';
    $filterValue = fn ($name, $default = null) => is_scalar($value = old($name, request($name, $default))) ? (string) $value : '';
    $appliedSecondary = Illuminate\Support\Arr::only($filters, ['event', 'actor', 'date', 'from', 'to']);
    $appliedRange = array_filter([$filters['from'] ?? $filters['date'] ?? null, $filters['to'] ?? $filters['date'] ?? null]);
    $secondaryCount = (int) !empty($filters['event']) + (int) !empty($filters['actor']) + (int) (bool) $appliedRange;
    $filterError = $errors->hasAny(['from', 'to', 'date', 'event', 'actor']);
    $dates = ['from' => $filterValue('from', $filterValue('date')), 'to' => $filterValue('to', $filterValue('date'))];
@endphp
<x-restaurant-management class="admin-screen-activity" title="Activity Trail" directory="Activity history" :description="$description" route="restaurant.logs"
    :records="$logs" :columns="['Date and time', 'User', 'Role', 'Action', 'Module', 'Description', 'Actions']" search="Search activity" :search-value="$filterValue('search')"
    placeholder="Action, order number, or user" empty-title="No activity recorded"
    empty-description="Create an order, record a payment, or update an order status to review the event here."
    :has-records="$activityCount > 0" aria-describedby="activity-role-note" page-indicator recover-page>
    <x-slot:summary>
        <x-restaurant-summary-cards label="Recorded activity" :metrics="[
            ['activity', 'Total activities', number_format($activityCount), 'Recorded activities'],
            ['calendar', 'Today’s activities', number_format($todayCount), 'Recorded today'],
            ['staff', 'Staff activity today', number_format($todayStaffCount), 'Staff with recorded activity'],
        ]" />
    </x-slot:summary>
    <x-slot:toolbar>
        <p class="sr-only" id="activity-role-note">{{ $roleNote }}</p>
        <div class="activity-toolbar">
            <form id="activity-search-form" method="GET" action="{{ route('restaurant.logs') }}#activity-search">
                @foreach($appliedSecondary as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <label class="mod-filter-field"><span>Search activity</span>
                    <span class="mod-search">
                        <x-restaurant-icon name="search" />
                        <input id="activity-search" name="search" type="search" maxlength="120" value="{{ $filterValue('search') }}" placeholder="Action, order number, or user">
                    </span>
                </label>
            </form>
            <button class="button button-primary activity-search-mobile" type="submit" form="activity-search-form">Search</button>
            <details class="mod-filter-toggle" data-filter-panel @if($filterError) open @endif>
                <summary id="activity-filter-trigger"><x-restaurant-icon name="filter" /> Filters
                    @if($secondaryCount)<span class="workspace-filter-count">{{ $secondaryCount }}<span class="sr-only"> applied {{ Str::plural('filter', $secondaryCount) }}</span></span>@endif
                </summary>
                <form class="mod-filter-controls" method="GET" action="{{ route('restaurant.logs') }}#activity-filter-trigger" aria-label="Activity filters">
                    <input type="hidden" name="search" value="{{ $filters['search'] ?? '' }}">
                    <x-restaurant-filter name="event" label="Action type" all="All action types" :selected="$filterValue('event')" :options="$events->mapWithKeys(fn ($action) => [$action => $activityActions[$action][0] ?? $action])" />
                    <x-restaurant-filter name="actor" label="User" all="All users" :selected="$filterValue('actor')" :options="$staff->pluck('name','id')" />
                    <div class="workspace-filter-dates">
                        @foreach($dates as $field => $value)
                            @php
                                $error = $errors->first($field) ?: ($field === 'from' ? $errors->first('date') : '');
                            @endphp
                            <div class="admin-field">
                                <label for="activity-{{ $field }}">{{ ucfirst($field) }}</label>
                                <input id="activity-{{ $field }}" type="date" name="{{ $field }}" value="{{ $value }}"
                                    @if($error) aria-invalid="true" aria-describedby="activity-{{ $field }}-error" @endif>
                                @if($error)
                                    <small class="mod-field-error" id="activity-{{ $field }}-error">{{ $error }} @if($value !== '') Submitted value <strong>{{ $value }}</strong>. @endif</small>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    @if(!empty($filters['search']))<small>Clearing filters also clears the search.</small>@endif
                    <div class="workspace-filter-actions">
                        <button class="button button-primary" type="submit">Apply filters</button>
                        <a class="button button-secondary" href="{{ route('restaurant.logs') }}#activity-filter-trigger">Clear filters</a>
                    </div>
                </form>
            </details>
            <button class="button button-primary activity-search-desktop" type="submit" form="activity-search-form">Search</button>
        </div>
        <div class="activity-applied-scope">
            <div aria-label="Applied activity filters">
                @if(!empty($filters['search']))<span class="workspace-filter-chip">Search “{{ $filters['search'] }}”</span>@endif
                @if(!empty($filters['event']))<span class="workspace-filter-chip">{{ $events->contains($filters['event']) ? ($activityActions[$filters['event']][0] ?? $filters['event']) : 'Selected action' }}</span>@endif
                @if(!empty($filters['actor']))<span class="workspace-filter-chip">{{ $staff->firstWhere('id', $filters['actor'])?->name ?? 'Selected user' }}</span>@endif
                @if($appliedRange)<span class="workspace-filter-chip">@if(count($appliedRange) === 2){{ implode(' to ', $appliedRange) }}@elseif(isset($appliedRange[0]))From {{ $appliedRange[0] }}@else Through {{ $appliedRange[1] }}@endif</span>@endif
                @if(!$secondaryCount && empty($filters['search']))<span>All activities</span>@endif
            </div>
            <p role="status">{{ number_format($logs->total()) }} matching {{ Str::plural('record', $logs->total()) }}</p>
        </div>
    </x-slot:toolbar>
    @foreach($logs as $event)
        @php
            [$action, $module] = $activityActions[$event->action] ?? [$event->action, '—'];
            $localTime = \App\Services\RestaurantBusinessDay::local($event->created_at);
            $number = $orderNumbers[$event->id] ?? null;
            $orderId = $orderIds[$number] ?? null;
        @endphp
        <tr class="restaurant-responsive-row">
            <th scope="row" data-label="Date and time"><time datetime="{{ $event->created_at->toIso8601String() }}"><span>{{ $localTime->format('j M Y') }}</span><small>{{ $localTime->format('H:i:s') }}</small></time></th>
            <td data-label="User">{{ $event->actor_name ?? $event->user?->name ?? 'Actor unavailable' }}</td>
            <td data-label="Role" aria-describedby="activity-role-note" title="{{ $roleNote }}">{{ \App\Models\User::ROLE_LABELS[$event->actor_role] ?? $event->user?->roleLabel() ?? '—' }}</td>
            <td data-label="Action">{{ $action }}</td>
            <td data-label="Module">{{ $module }}</td>
            <td data-label="Description">
                <div class="activity-description"><p>{{ $event->description }}</p>
                    @if($orderId)
                        <small class="admin-event-order"><a class="restaurant-order-reference" data-order-preview href="{{ route('restaurant.orders', ['order' => $orderId]) }}" aria-label="View related order {{ $number }}">{{ $number }}</a></small>
                    @endif
                </div>
            </td>
            <td data-label="Actions"><button class="button button-secondary audit-view-button" type="button" data-dialog-open="activity-details-{{ $event->id }}" aria-haspopup="dialog" aria-label="View details for {{ $action }} at {{ $localTime->format('Y-m-d H:i:s') }}, event {{ $event->id }}">View details</button></td>
        </tr>
    @endforeach
</x-restaurant-management>
@foreach($logs as $event)
    @php
        [$action, $module] = $activityActions[$event->action] ?? [$event->action, '—'];
        $number = $orderNumbers[$event->id] ?? null;
        $orderId = $orderIds[$number] ?? null;
    @endphp
    <x-restaurant-dialog :id="'activity-details-'.$event->id" title="Activity Details" :caption="$action">
        <dl class="ov-info-list audit-detail">
            <div><dt>User</dt><dd>{{ $event->actor_name ?? $event->user?->name ?? 'Actor unavailable' }}</dd></div>
            <div><dt>Role</dt><dd aria-describedby="activity-role-note" title="{{ $roleNote }}">{{ \App\Models\User::ROLE_LABELS[$event->actor_role] ?? $event->user?->roleLabel() ?? '—' }}</dd></div>
            @if($event->actor_id)<div><dt>Staff ID</dt><dd>{{ $event->actor_id }}</dd></div>@endif
            @if($event->initiator_id && $event->initiator_id !== $event->actor_id)<div><dt>Requested by</dt><dd>{{ $event->initiator_name }} · Staff #{{ $event->initiator_id }}</dd></div>@endif
            @if($event->authorizer_id)<div><dt>Reviewed by</dt><dd>{{ $event->authorizer_name }} · Staff #{{ $event->authorizer_id }}</dd></div>@endif
            @if(filled($event->action_details['reason'] ?? null))<div><dt>Reason</dt><dd>{{ $event->action_details['reason'] }}</dd></div>@endif
            @include('restaurant.partials.order-action-impact', ['details' => $event->action_details])
            <div><dt>Action type</dt><dd>{{ $action }} <small>{{ $event->action }}</small></dd></div>
            <div><dt>Module</dt><dd>{{ $module }}</dd></div>
            <div><dt>Date and time</dt><dd><time datetime="{{ $event->created_at->toIso8601String() }}">{{ \App\Services\RestaurantBusinessDay::local($event->created_at)->format('Y-m-d H:i:s') }}</time></dd></div>
            <div><dt>Description</dt><dd>{{ $event->description ?: '—' }}</dd></div>
            @if($number)
                <div><dt>Order reference</dt><dd>@if($orderId)<a class="restaurant-order-reference" data-order-preview href="{{ route('restaurant.orders', ['order' => $orderId]) }}">{{ $number }}</a>@else{{ $number }}@endif</dd></div>
            @endif
        </dl>
    </x-restaurant-dialog>
@endforeach
@endsection
