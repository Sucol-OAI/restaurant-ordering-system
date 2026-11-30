@section('title', 'Table Management')

@section('contents')
@fragment('table-workspace')
@php
    $canManage = in_array(auth()->user()->role, ['admin', 'manager'], true);
    $canDelete = auth()->user()->isAdmin();
    $focusId = session('table_focus');
    $stalePage = $tables->total() > 0 && $tables->currentPage() > $tables->lastPage();
@endphp
<section class="mod-workspace admin-screen admin-screen-tables">
    <header class="mod-heading table-heading">
        <div><h1>Table Management</h1><p>Seat guests or release a table once the party has left.</p></div>
        @if($canManage)
            <button class="button button-primary" type="button" data-dialog-open="record-create" aria-haspopup="dialog"><x-restaurant-icon name="plus" /> Add Table</button>
        @endif
    </header>
    @unless(old('_record_form'))<x-restaurant-errors />@endunless

    <dl class="panel stage-table-summary" aria-label="Table availability" @if($focusId && !$tables->contains('id', $focusId)) tabindex="-1" autofocus @endif>
        @foreach(['Available' => $counts['available'] ?? 0, 'Occupied' => $counts['occupied'] ?? 0, 'Inactive' => $counts['inactive'] ?? 0, 'Total tables' => $counts->sum()] as $label => $count)
            <div><dt>{{ $label }}</dt><dd>{{ $count }}</dd></div>
        @endforeach
    </dl>

    <section class="restaurant-directory" aria-label="Table directory">
        <form class="table-board-filters" method="GET" action="{{ route('restaurant.tables') }}">
            <label class="mod-filter-field table-board-search"><span>Search tables</span>
                <span class="table-search-input"><x-restaurant-icon name="search" /><input name="search" type="search" value="{{ request('search') }}" placeholder="Table number"></span>
            </label>
            <x-restaurant-filter name="status" label="Status" all="All statuses" :options="['available' => 'Available', 'occupied' => 'Occupied', 'inactive' => 'Inactive']" />
            <x-restaurant-filter name="sort" label="Sort by" :options="['asc' => 'Number ascending', 'desc' => 'Number descending']" :all="null" selected="{{ request('sort', 'asc') }}" />
            <div class="table-board-filter-actions">
                <button class="button button-secondary" type="submit">Apply filters</button>
                <a class="button button-quiet" href="{{ route('restaurant.tables') }}">Clear filters</a>
            </div>
        </form>
        <p class="management-filter-summary" role="status">{{ $tables->total() }} {{ Str::plural('table', $tables->total()) }}</p>
        <div class="table-board">
            @foreach($tables as $table)
                @php
                    $isOccupied = $table->status === 'occupied';
                    $isInactive = $table->status === 'inactive';
                    $hasActiveOrders = $table->active_orders_exists;
                    $activeOrder = $table->activeOrders->first();
                    $activationRestriction = $isOccupied ? 'Table occupied' : ($hasActiveOrders ? 'Active order' : null);
                    $statusIcon = $isOccupied ? 'tables' : ($isInactive ? 'x' : 'check');
                @endphp
                <article class="panel table-card" data-sync-key="{{ $table->id }}" aria-labelledby="table-label-{{ $table->id }}">
                    <header class="table-card-heading">
                        <h2 id="table-label-{{ $table->id }}">{{ $table->label }}</h2>
                        <x-restaurant-status :name="$table->availability()" :icon="$statusIcon" />
                    </header>
                    <p class="table-card-context muted" id="table-context-{{ $table->id }}">
                        @if($hasActiveOrders)
                            Active order in progress @if($activeOrder) · {{ $activeOrder->order_number }} @endif
                        @elseif($isInactive)
                            Unavailable for seating
                        @elseif($isOccupied)
                            No active order · confirm guests have left
                        @else
                            Ready to seat
                        @endif
                    </p>
                    <div class="table-card-actions">
                        @if($isOccupied)
                            <button class="button button-secondary" type="button" aria-label="Mark {{ $table->label }} available" aria-describedby="table-context-{{ $table->id }}"
                                @if($hasActiveOrders) disabled @else data-dialog-open="table-release-{{ $table->id }}" aria-haspopup="dialog" @endif>Mark Available</button>
                        @elseif(!$isInactive && $hasActiveOrders)
                            <button class="button button-secondary" type="button" aria-label="Mark {{ $table->label }} occupied" aria-describedby="table-context-{{ $table->id }}" disabled>Mark Occupied</button>
                        @elseif(!$isInactive)
                            <form class="table-card-seat" method="POST" action="{{ route('restaurant.tables.status', $table) }}">
                                @csrf @method('PATCH')
                                @include('restaurant.partials.table-state-fields', ['targetStatus' => 'occupied'])
                                <button class="button button-secondary" type="submit" aria-label="Mark {{ $table->label }} occupied">Mark Occupied</button>
                            </form>
                        @endif
                        <button class="button button-quiet" type="button" data-dialog-open="table-view-{{ $table->id }}" aria-label="View {{ $table->label }}" aria-haspopup="dialog"
                            @if(!$canManage && $focusId === $table->id) autofocus @endif>View table</button>
                        @if($canManage)
                            <x-restaurant-actions :id="'table-actions-'.$table->id" :label="$table->label" :autofocus="$focusId === $table->id">
                                <button class="record-menu-item" type="button" data-dialog-open="table-edit-{{ $table->id }}" aria-haspopup="dialog"><x-restaurant-icon name="edit" /> Edit Table</button>
                                <button class="record-menu-item" type="button" @if($activationRestriction) aria-disabled="true" @else data-dialog-open="table-activation-{{ $table->id }}" aria-haspopup="dialog" @endif>
                                    <x-restaurant-icon :name="$isInactive ? 'check' : 'x'" />
                                    <span>{{ $isInactive ? 'Activate' : 'Deactivate' }} @if($activationRestriction)<small>{{ $activationRestriction }}</small>@endif</span>
                                </button>
                                @if($canDelete && !$table->orders_exists && !$isOccupied)
                                    <button class="record-menu-item record-menu-danger" type="button" data-dialog-open="table-delete-{{ $table->id }}" aria-haspopup="dialog"><x-restaurant-icon name="trash" /> Delete Table</button>
                                @endif
                            </x-restaurant-actions>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
        @if($stalePage)
            <div class="mod-empty">
                <h2>This page is no longer available</h2>
                <p>Return to the first page of the current results.</p>
                <a class="button button-secondary" href="{{ $tables->url(1) }}">Go to first page</a>
            </div>
        @elseif($tables->isEmpty())
            <div class="mod-empty">
                <h2>{{ $counts->isEmpty() ? 'No tables yet' : 'No matching tables' }}</h2>
                @if($counts->isEmpty())
                    <p>{{ $canManage ? 'Add a table to start the directory.' : 'Ask a manager to set up tables for dine-in service.' }}</p>
                @else
                    <p>Clear the filters to see all tables.</p>
                    <a class="button button-secondary" href="{{ route('restaurant.tables') }}">Clear filters</a>
                @endif
            </div>
        @endif
        @unless($stalePage)
            <x-restaurant-pagination :records="$tables" label="tables" />
        @endunless
    </section>
</section>
@if($canManage)
    @include('restaurant.partials.table-form', ['table' => null])
@endif
@foreach($dialogTables as $table)
    @php($hasActiveOrders = $table->active_orders_exists)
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
            @if($table->activeOrders->isNotEmpty())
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
