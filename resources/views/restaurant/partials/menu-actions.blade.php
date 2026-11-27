<x-restaurant-actions :id="'menu-actions-'.$item->id.'-'.$suffix" :label="$item->name">
    <button class="record-menu-item" type="button" data-dialog-open="menu-view-{{ $item->id }}"><x-restaurant-icon name="orders" /> View</button>
    <button class="record-menu-item" type="button" data-dialog-open="menu-edit-{{ $item->id }}"><x-restaurant-icon name="edit" /> Edit</button>
    <form method="POST" action="{{ route('restaurant.menu.toggle', $item) }}">@csrf @method('PATCH')
        <button class="record-menu-item" type="submit"><x-restaurant-icon :name="$item->is_available ? 'x' : 'check'" /> {{ $item->is_available ? 'Mark unavailable' : 'Mark available' }}</button>
    </form>
    @if(auth()->user()->isAdmin())
    <button class="record-menu-item record-menu-danger" type="button" data-dialog-open="menu-delete-{{ $item->id }}" @disabled($item->order_items_exists)>
        <x-restaurant-icon name="trash" /><span>Delete @if($item->order_items_exists)<small>Linked to saved orders</small>@endif</span>
    </button>
    @endif
</x-restaurant-actions>
