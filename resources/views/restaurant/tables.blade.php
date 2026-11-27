@section('title', 'Table Management')

@section('contents')
@fragment('table-workspace')
@php
    $canManage = in_array(auth()->user()->role, ['admin', 'manager'], true);
    $canDelete = auth()->user()->isAdmin();
    $focusId = session('table_focus');
@endphp
<x-restaurant-management class="admin-screen-tables" title="Table Management" directory="Table directory" description="Check availability, seat guests, and release tables for the next party." route="restaurant.tables"
    :records="$tables" :columns="['Table number', 'Status', 'Actions']" :add="$canManage ? 'Add Table' : null" search="Search tables" placeholder="Table number"
    empty-title="No tables yet" :empty-description="$canManage ? 'Add a table to start the directory.' : 'Ask a manager to set up tables for dine-in service.'"
    :has-records="$counts->isNotEmpty()" :recover-page="true">
    <x-slot:summary><dl class="admin-report-values stage-table-summary" aria-label="Table availability" @if($focusId && !$tables->contains('id', $focusId)) tabindex="-1" autofocus @endif>
        @foreach(['available', 'occupied', 'inactive'] as $status)
            <div><dt><x-restaurant-status :name="$status" /></dt><dd>{{ $counts[$status] ?? 0 }}</dd></div>
        @endforeach
    </dl></x-slot:summary>
    <x-slot:filters>
        <x-restaurant-filter name="status" label="Status" all="All statuses" :options="['available' => 'Available', 'occupied' => 'Occupied', 'inactive' => 'Inactive']" />
        <x-restaurant-filter name="sort" label="Sort by" :options="['asc' => 'Ascending', 'desc' => 'Descending']" :all="null" selected="{{ request('sort', 'asc') }}" />
    </x-slot:filters>
    @foreach($tables as $table)
        @php
            $isOccupied = $table->status === 'occupied';
            $isInactive = $table->status === 'inactive';
            $hasActiveOrders = $table->activeOrders->isNotEmpty();
            $activationRestriction = $isOccupied ? 'Table occupied' : ($hasActiveOrders ? 'Active order' : null);
        @endphp
        <tr class="restaurant-responsive-row" data-sync-key="{{ $table->id }}">
            <th scope="row" data-label="Table number">{{ $table->label }}</th>
            <td data-label="Status"><x-restaurant-status :name="$table->availability()" /></td>
            <td data-label="Actions">
                <x-restaurant-actions :id="'table-actions-'.$table->id" :label="$table->label" :autofocus="$focusId === $table->id">
                    <button class="record-menu-item" type="button" data-dialog-open="table-view-{{ $table->id }}" aria-haspopup="dialog"><x-restaurant-icon name="tables" /> View Table</button>
                    @unless($isInactive)
                        <hr class="table-menu-separator">
                        @if($isOccupied)
                            <button class="record-menu-item" type="button" @if($hasActiveOrders) aria-disabled="true" @else data-dialog-open="table-release-{{ $table->id }}" aria-haspopup="dialog" @endif>
                                <x-restaurant-icon name="check" /><span>Mark Available @if($hasActiveOrders)<small>Active order</small>@endif</span>
                            </button>
                        @elseif($hasActiveOrders)
                            <button class="record-menu-item" type="button" aria-disabled="true"><x-restaurant-icon name="tables" /><span>Mark Occupied <small>Active order</small></span></button>
                        @else
                            <form method="POST" action="{{ route('restaurant.tables.status', $table) }}">
                                @csrf @method('PATCH')
                                @include('restaurant.partials.table-state-fields', ['targetStatus' => 'occupied'])
                                <button class="record-menu-item" type="submit"><x-restaurant-icon name="tables" /> Mark Occupied</button>
                            </form>
                        @endif
                    @endunless
                    @if($canManage)
                        <hr class="table-menu-separator">
                        <button class="record-menu-item" type="button" data-dialog-open="table-edit-{{ $table->id }}" aria-haspopup="dialog"><x-restaurant-icon name="edit" /> Edit Table</button>
                        <button class="record-menu-item" type="button" @if($activationRestriction) aria-disabled="true" @else data-dialog-open="table-activation-{{ $table->id }}" aria-haspopup="dialog" @endif>
                            <x-restaurant-icon :name="$isInactive ? 'check' : 'x'" />
                            <span>{{ $isInactive ? 'Activate' : 'Deactivate' }} @if($activationRestriction)<small>{{ $activationRestriction }}</small>@endif</span>
                        </button>
                        @if($canDelete && !$table->orders_exists && !$isOccupied)
                            <button class="record-menu-item record-menu-danger" type="button" data-dialog-open="table-delete-{{ $table->id }}" aria-haspopup="dialog"><x-restaurant-icon name="trash" /> Delete Table</button>
                        @endif
                    @endif
                </x-restaurant-actions>
            </td>
        </tr>
    @endforeach
</x-restaurant-management>
@if($canManage)
    @include('restaurant.partials.table-form', ['table' => null])
@endif
@foreach($dialogTables as $table)
    @php($hasActiveOrders = $table->activeOrders->isNotEmpty())
    @if($canManage) @include('restaurant.partials.table-form') @endif
    <x-restaurant-dialog :id="'table-view-'.$table->id" :title="$table->label" caption="Restaurant table" width="compact">
        <dl class="ov-info-list">
            <div><dt>Table number</dt><dd>{{ $table->label }}</dd></div>
            <div><dt>Status</dt><dd><x-restaurant-status :name="$table->availability()" /></dd></div>
            <div><dt>Active order count</dt><dd>{{ $table->activeOrders->count() }}</dd></div>
        </dl>
        <div class="table-dialog-occupancy">
            <h3>Occupancy</h3>
            @if($table->status === 'occupied')
                <p>{{ $hasActiveOrders ? 'Active order in progress. Complete or cancel active orders before releasing this table.' : 'Mark this table Available after the customers leave and the table is ready.' }}</p>
            @elseif($table->status === 'inactive')
                <p>An authorized staff member must activate this table before it can be assigned to dine-in orders.</p>
            @elseif($hasActiveOrders)
                <p>An active order is linked to this table. Ask a manager to review the table status before seating guests.</p>
            @else
                <p>This table is ready for customers.</p>
            @endif
            @if($hasActiveOrders)
                <ul class="table-related-orders" aria-label="Active orders">
                    @foreach($table->activeOrders as $order)
                        <li><a class="restaurant-order-reference" href="{{ route('restaurant.orders', ['order' => $order->id]) }}">{{ $order->order_number }}</a><x-restaurant-status :name="$order->status" /></li>
                    @endforeach
                </ul>
            @endif
            @if($canManage && $table->status === 'occupied')
                <p>Mark the table Available before deactivating it{{ $canDelete && !$table->orders_exists ? ' or deleting it' : '' }}.</p>
            @elseif($canManage && $hasActiveOrders)
                <p>Complete or cancel active orders before changing activation.</p>
            @endif
            @if($canDelete && $table->orders_exists)
                <p>Tables linked to saved orders cannot be deleted.</p>
            @endif
        </div>
    </x-restaurant-dialog>
    @if($table->status === 'occupied' && !$hasActiveOrders)
        <x-restaurant-confirmation :id="'table-release-'.$table->id" title="Mark Table Available?" :subject="$table->label" :action="route('restaurant.tables.status', $table)" confirm="Mark Available">
            <x-slot:fields>@include('restaurant.partials.table-state-fields', ['targetStatus' => 'available'])</x-slot:fields>
            Confirm that the customers have left and the table is ready for the next party.
        </x-restaurant-confirmation>
    @endif
    @if($canManage && $table->status !== 'occupied' && !$hasActiveOrders)
        @php($action = $table->status === 'available' ? 'Deactivate' : 'Activate')
        <x-restaurant-confirmation :id="'table-activation-'.$table->id" :title="$action.' Table?'" :subject="$table->label" :action="route('restaurant.tables.activation', $table)" :confirm="$action">
            <x-slot:fields>@include('restaurant.partials.table-state-fields', ['targetStatus' => $table->status === 'available' ? 'inactive' : 'available'])</x-slot:fields>
            {{ $action }} {{ $table->label }} for dine-in assignments.
        </x-restaurant-confirmation>
    @endif
    @if($canDelete && !$table->orders_exists && $table->status !== 'occupied')
        <x-restaurant-confirmation :id="'table-delete-'.$table->id" title="Delete Table?" :subject="$table->label" method="DELETE" :action="route('restaurant.tables.delete', $table)" confirm="Delete" danger>
            {{ $table->label }} will be removed from Table Management.
        </x-restaurant-confirmation>
    @endif
@endforeach
@endfragment
@endsection
@includeWhen(request()->header('X-Workspace-Scope') !== 'tables', 'layouts.restaurant')
