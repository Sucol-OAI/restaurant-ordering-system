@extends('layouts.restaurant')
@section('title', 'Menu Categories')

@section('contents')
<x-restaurant-management class="admin-screen-categories" title="Menu Categories" directory="Category directory" description="Group menu items and review their assignments." route="restaurant.categories"
    :records="$categories" :columns="['Category', 'Description', 'Menu items', 'Actions']" add="Add Category" search="Search categories" placeholder="Category name"
    empty-title="No menu categories yet" empty-description="Add a category to organize your ordering menu.">
    <x-slot:filters>
        <x-restaurant-filter name="assignment" label="Usage" all="All categories" :options="['assigned' => 'Assigned items', 'empty' => 'No items']" />
        <x-restaurant-filter name="sort" label="Sort by" :options="['recent' => 'Recently added', 'name' => 'Name A–Z', 'count' => 'Most menu items']" :all="null" selected="{{ request('sort', 'recent') }}" />
    </x-slot:filters>
    @foreach($categories as $category)
        <tr class="restaurant-responsive-row">
            <th scope="row" data-label="Category"><button class="mod-record-link" type="button" data-dialog-open="category-view-{{ $category->id }}">{{ $category->category_name }}</button>
                @unless($category->is_active)<small><x-restaurant-status name="inactive" /></small>@endunless
            </th>
            <td data-label="Description">{{ $category->description ?: '—' }}</td>
            <td data-label="Menu items"><strong>{{ $category->menu_items_count }}</strong></td>
            <td data-label="Actions"><x-restaurant-actions :id="'category-actions-'.$category->id" :label="$category->category_name">
                <button class="record-menu-item" type="button" data-dialog-open="category-view-{{ $category->id }}"><x-restaurant-icon name="eye" /> View</button>
                <button class="record-menu-item" type="button" data-dialog-open="category-edit-{{ $category->id }}"><x-restaurant-icon name="edit" /> Edit</button>
                <button class="record-menu-item" type="button" data-dialog-open="category-items-{{ $category->id }}"><x-restaurant-icon name="menu" /> View menu items</button>
                <button class="record-menu-item" type="button" data-dialog-open="category-toggle-{{ $category->id }}"><x-restaurant-icon :name="$category->is_active ? 'x' : 'check'" /> {{ $category->is_active ? 'Deactivate' : 'Activate' }}</button>
                @if(auth()->user()->isAdmin())
                <button class="record-menu-item record-menu-danger" type="button" data-dialog-open="category-delete-{{ $category->id }}" @disabled($category->menu_items_count > 0)><x-restaurant-icon name="trash" /><span>Delete @if($category->menu_items_count)<small>Contains assigned items</small>@endif</span></button>
                @endif
            </x-restaurant-actions></td>
        </tr>
    @endforeach
</x-restaurant-management>

@include('restaurant.partials.category-form', ['category' => null])
@foreach($categories as $category)
    @include('restaurant.partials.category-form')
    <x-restaurant-dialog :id="'category-view-'.$category->id" :title="$category->category_name" caption="Menu category" width="compact">
        <div class="category-record">
            <div class="category-record-intro">
                <div><p>{{ $category->description ?: 'No description provided.' }}</p><x-restaurant-status :name="$category->is_active ? 'active' : 'inactive'" /></div>
                <dl><dt>Assigned items</dt><dd>{{ $category->menu_items_count }}</dd></dl>
            </div>
            <section class="category-record-items" aria-label="Menu assignments">
                <h3>Menu assignments</h3>
                @if($category->menuItems->isNotEmpty())
                    <ul>
                        @foreach($category->menuItems->sortBy('name')->take(3) as $item)
                            <li><span>{{ $item->name }}</span><x-restaurant-status :name="$category->is_active && $item->is_available ? 'available' : 'unavailable'" /></li>
                        @endforeach
                    </ul>
                    @if($category->menu_items_count > 3)<p class="muted">{{ $category->menu_items_count - 3 }} more in View menu items.</p>@endif
                @else
                    <p class="muted">No items are assigned to this category yet.</p>
                @endif
            </section>
            @if(auth()->user()->isAdmin())
                <section class="admin-danger-zone" aria-label="Delete category">
                    <p>{{ $category->menu_items_count ? 'Reassign the menu items before deleting this category.' : 'Permanently remove this category.' }}</p>
                    <button class="button button-danger" type="button" data-dialog-open="category-delete-{{ $category->id }}" @disabled($category->menu_items_count)>Delete category</button>
                </section>
            @endif
        </div>
        <x-slot:footer>
            <button class="button button-secondary" type="button" data-dialog-close>Close</button>
            <button class="button button-secondary" type="button" data-dialog-open="category-items-{{ $category->id }}" data-dialog-replace><x-restaurant-icon name="menu" /> View menu items</button>
            <button class="button button-primary" type="button" data-dialog-open="category-edit-{{ $category->id }}" data-dialog-replace><x-restaurant-icon name="edit" /> Edit category</button>
        </x-slot:footer>
    </x-restaurant-dialog>
    <x-restaurant-dialog :id="'category-items-'.$category->id" title="Assigned menu items" :caption="$category->category_name.' · '.$category->menu_items_count.' assigned '.Str::plural('item', $category->menu_items_count)">
        @if($category->menuItems->isNotEmpty())
            <div class="category-assignment-columns" aria-hidden="true"><span>Menu item</span><span>Price</span></div>
            <ul class="category-item-list" aria-label="Assigned menu items">
                @foreach($category->menuItems->sortBy('name') as $item)
                    <li><div><strong>{{ $item->name }}</strong><x-restaurant-status :name="$category->is_active && $item->is_available ? 'available' : 'unavailable'" /></div><span class="numeric">₱{{ number_format($item->price, 2) }}</span></li>
                @endforeach
            </ul>
        @else
            <div class="mod-empty"><h3>No assigned menu items</h3><p>Assign an item to this category from Menu Items.</p></div>
        @endif
        <x-slot:footer>
            <a class="button button-secondary" href="{{ route('restaurant.menu', ['category' => $category->id]) }}"><x-restaurant-icon name="arrow-right" /> Open Menu Items</a>
            <button class="button button-primary" type="button" data-dialog-close data-back-to-category>Close</button>
        </x-slot:footer>
    </x-restaurant-dialog>
    @php($action = $category->is_active ? 'Deactivate' : 'Activate')
    <x-restaurant-confirmation :id="'category-toggle-'.$category->id" :title="$action.' Category?'" :subject="$category->category_name" :action="route('restaurant.categories.toggle', $category)" :confirm="$action">
        @if($category->is_active) Items in {{ $category->category_name }} will be unavailable for new orders.
        @else Items in {{ $category->category_name }} can be ordered again according to their saved availability. @endif
    </x-restaurant-confirmation>
    @if(auth()->user()->isAdmin() && !$category->menu_items_count)
        <x-restaurant-confirmation :id="'category-delete-'.$category->id" title="Delete Category?" :subject="$category->category_name" method="DELETE" :action="route('restaurant.categories.delete', $category)" confirm="Delete" danger>
            {{ $category->category_name }} will be removed from Menu Categories.
        </x-restaurant-confirmation>
    @endif
@endforeach
@endsection
