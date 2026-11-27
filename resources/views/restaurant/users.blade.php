@extends('layouts.restaurant')
@section('title', 'Staff Accounts')


@push('restaurant-styles')
    <link rel="stylesheet" href="{{ asset('restaurant-ui/account-deletion.css') }}">
@endpush
@push('restaurant-scripts')
    <script src="{{ asset('restaurant-ui/account-deletion.js') }}" defer></script>
@endpush

@section('contents')
<x-restaurant-management class="admin-screen-staff" title="Staff Accounts" directory="Staff directory" :description="$canManageStaff ? 'Manage account details, roles, and access.' : 'Manage Cashier accounts and access.'" route="restaurant.users"
    :records="$users" :columns="['Name', 'Email', 'Role', 'Status', 'Actions']" add="Add Staff" search="Search staff" placeholder="Name or email"
    empty-title="No staff accounts yet" empty-description="Add an account to give a team member access.">

    @if($canManageStaff)
        <x-slot:headingActions>
            <button id="deletion-admin-entry" type="button" class="button button-secondary" data-dialog-open="deletion-admin-dialog"
                aria-haspopup="dialog" aria-label="Account Deletion Requests{{ $deletionPendingCount ? ', '.$deletionPendingCount.' pending' : '' }}"
                data-list="{{ route('account-deletion.index') }}" data-state="{{ route('account-deletion.state') }}"
                @if(request()->has('deletion_request')) data-review="{{ route('account-deletion.show', max(0, request()->integer('deletion_request'))) }}" @endif>
                Account Deletion Requests <span class="deletion-count" @if(!$deletionPendingCount) hidden @endif>{{ $deletionPendingCount }}</span>
            </button>
        </x-slot:headingActions>
    @endif
    <x-slot:filters>
        <x-restaurant-filter name="role" label="Role" all="All roles" :options="$roles" />
        <x-restaurant-filter name="status" label="Status" all="All statuses" :options="['active' => 'Active', 'inactive' => 'Inactive']" />
        <x-restaurant-filter name="sort" label="Sort by" :all="null" :selected="request('sort', 'recent')" :options="['recent' => 'Recently added', 'name' => 'Name A–Z', 'role' => 'Role A–Z']" />
    </x-slot:filters>
    @foreach($users as $user)
        @php($hasRemovalHistory = $user->orders_count || $user->activity_logs_exists || $user->attributed_activity_exists || $user->deletion_requests_exists || $user->deletion_resolutions_exists)
        <tr class="restaurant-responsive-row">
            <th scope="row" data-label="Name">
                <div class="mod-menu-item admin-person">
                    <span class="admin-avatar" aria-hidden="true">
                        {{ str($user->name)->explode(' ')->filter()->take(2)->map(fn ($word) => str($word)->substr(0, 1)->upper())->implode('') }}
                        @if($user->profile_image_url)<img src="{{ $user->profile_image_url }}" alt="">@endif
                    </span>
                    <div><button class="mod-record-link" type="button" data-dialog-open="staff-view-{{ $user->id }}">{{ $user->name }}</button>
                        @if($user->id === auth()->id())<small>Your account</small>@endif
                    </div>
                </div>
            </th>
            <td data-label="Email">{{ $user->email }}</td>
            <td data-label="Role"><span class="staff-role">{{ $user->roleLabel() }}</span></td>
            <td data-label="Status"><x-restaurant-status :name="$user->status" /></td>
            <td data-label="Actions"><x-restaurant-actions :id="'staff-actions-'.$user->id" :label="$user->name">
                <button class="record-menu-item" type="button" data-dialog-open="staff-view-{{ $user->id }}"><x-restaurant-icon name="user" /> View</button>
                <button class="record-menu-item" type="button" data-dialog-open="staff-edit-{{ $user->id }}"><x-restaurant-icon name="edit" /> Edit</button>
                <button class="record-menu-item" type="button" data-dialog-open="staff-toggle-{{ $user->id }}" @disabled($user->id === auth()->id())>
                    <x-restaurant-icon :name="$user->status === 'active' ? 'x' : 'check'" /><span>{{ $user->status === 'active' ? 'Deactivate' : 'Activate' }} @if($user->id === auth()->id())<small>Your current account</small>@endif</span>
                </button>
                @if($canManageStaff)
                <button class="record-menu-item record-menu-danger" type="button" data-dialog-open="staff-delete-{{ $user->id }}"
                    @disabled($user->id === auth()->id() || $hasRemovalHistory)>
                    <x-restaurant-icon name="trash" /><span>Delete
                        @if($user->id === auth()->id())<small>Your current account</small>
                        @elseif($hasRemovalHistory)<small>Linked to saved history</small>@endif
                    </span>
                </button>
                @endif
            </x-restaurant-actions></td>
        </tr>
    @endforeach
</x-restaurant-management>

@if($canManageStaff)
    <x-restaurant-dialog id="deletion-admin-dialog" title="Account Deletion Requests" caption="Staff Accounts" width="compact">
        <div data-deletion-feedback class="mod-alert" role="status" hidden></div>
        <section data-deletion-body aria-live="polite">Loading account deletion requests…</section>
    </x-restaurant-dialog>
@endif

@include('restaurant.partials.staff-form', ['user' => null])
<div data-staff-record-dialogs>
@foreach($users as $user)
    @php($hasRemovalHistory = $user->orders_count || $user->activity_logs_exists || $user->attributed_activity_exists || $user->deletion_requests_exists || $user->deletion_resolutions_exists)
    @php($action = $user->status === 'active' ? 'Deactivate' : 'Activate')
    <x-restaurant-dialog :id="'staff-view-'.$user->id" :title="$user->name" caption="Staff account">
        <div class="staff-record">
            <div class="staff-record-identity">
                <span class="admin-avatar" aria-hidden="true">
                    {{ str($user->name)->explode(' ')->filter()->take(2)->map(fn ($word) => str($word)->substr(0, 1)->upper())->implode('') }}
                    @if($user->profile_image_url)<img src="{{ $user->profile_image_url }}" alt="">@endif
                </span>
                <div><strong>{{ $user->email }}</strong><p><span class="staff-role">{{ $user->roleLabel() }}</span><x-restaurant-status :name="$user->status" /></p></div>
            </div>
            <section class="staff-record-access" aria-label="Account access">
                <div><h3>Account access</h3><p>{{ $user->orders_count }} linked {{ Str::plural('order', $user->orders_count) }}</p></div>
                <button class="button button-secondary" type="button" data-dialog-open="staff-toggle-{{ $user->id }}" @disabled($user->id === auth()->id())>{{ $action }}</button>
            </section>
            @if($canManageStaff)
                <section class="admin-danger-zone" aria-label="Delete account">
                    <p>{{ $user->id === auth()->id() ? 'Your own account is managed in My Profile.' : ($hasRemovalHistory ? 'Saved orders, activity, or request history prevent deletion.' : 'Permanently remove this staff account.') }}</p>
                    <button class="button button-danger" type="button" data-dialog-open="staff-delete-{{ $user->id }}" @disabled($user->id === auth()->id() || $hasRemovalHistory)>Delete account</button>
                </section>
            @endif
        </div>
        <x-slot:footer>
            <button class="button button-secondary" type="button" data-dialog-close>Close</button>
            @if($canManageStaff)<button class="button button-secondary" type="button" data-dialog-open="staff-reset-{{ $user->id }}">Send password reset link</button>@endif
            <button class="button button-primary" type="button" data-dialog-open="staff-edit-{{ $user->id }}" data-dialog-replace><x-restaurant-icon name="edit" /> Edit account</button>
        </x-slot:footer>
    </x-restaurant-dialog>
    @include('restaurant.partials.staff-form')
    @unless($user->id === auth()->id())
        <x-restaurant-confirmation :id="'staff-toggle-'.$user->id" :title="$action.' Staff Account?'" :subject="$user->name" :action="route('restaurant.users.toggle', $user)" :confirm="$action" :danger="$user->status === 'active'">
            <x-slot:fields><input type="hidden" name="expected_status" value="{{ $user->status }}"></x-slot:fields>
            @if($user->status === 'active'){{ $user->name }} will be signed out on all devices and will need an active account to sign in again.
            @else{{ $user->name }} can sign in again with their credentials.@endif
        </x-restaurant-confirmation>
    @endunless
    @if($canManageStaff)
    <x-restaurant-confirmation :id="'staff-reset-'.$user->id" title="Send a password reset link?" :subject="$user->name" method="POST"
        :action="route('restaurant.users.reset-password', $user)" confirm="Send reset link">
        Send password recovery instructions to {{ $user->email }}.
    </x-restaurant-confirmation>
    @unless($user->id === auth()->id() || $user->orders_count || $user->activity_logs_exists)
        <x-restaurant-confirmation :id="'staff-delete-'.$user->id" title="Delete Staff Account?" :subject="$user->name" method="DELETE"
            :action="route('restaurant.users.delete', $user)" confirm="Delete" danger>
            {{ $user->name }} will lose staff access and their account will be permanently deleted.
        </x-restaurant-confirmation>
    @endunless
    @endif
@endforeach
</div>
@endsection
