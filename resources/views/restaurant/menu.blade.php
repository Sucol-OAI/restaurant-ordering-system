@extends('layouts.restaurant')
@section('title', 'Menu Items')

@section('contents')
<section class="mod-workspace mod-menu management-list" aria-labelledby="mod-menu-title">
    <header class="mod-heading">
        <div><h1 id="mod-menu-title">Menu Items</h1><p>Manage the dishes and drinks available for ordering.</p></div>
        <button class="button button-primary" type="button" data-dialog-open="menu-create" aria-haspopup="dialog" @disabled($categories->isEmpty())><x-restaurant-icon name="plus" /> Add Menu Item</button>
    </header>
    @if($categories->isEmpty())
        <p class="mod-review-note">A category is required before adding menu items. <a href="{{ route('restaurant.categories') }}">Add a category</a></p>
    @endif
    @unless(old('_menu_form'))<x-restaurant-errors />@endunless
    <form class="mod-menu-toolbar mod-toolbar" aria-label="Menu filters" method="GET" action="{{ route('restaurant.menu') }}">
        <label class="mod-search">
            <x-restaurant-icon name="search" />
            <span class="sr-only">Search menu items</span>
            <input name="search" type="search" placeholder="Search by item name" value="{{ request('search') }}" maxlength="150" data-submit-search>
        </label>
        <label class="mod-filter-field"><span>Sort by</span>
            <select name="sort" data-submit-change>
                @foreach(['recent' => 'Recently added', 'name' => 'Item name', 'price-asc' => 'Price low to high', 'price-desc' => 'Price high to low'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('sort', 'recent') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <details class="mod-filter-toggle">
            <summary><x-restaurant-icon name="filter" /> Filters</summary>
            <div class="mod-filter-controls">
                <label class="mod-filter-field"><span>Category</span><select name="category">
                    <option value="">All categories</option>
                    @foreach($categories as $category)<option value="{{ $category->id }}" @selected(request('category') == $category->id)>{{ $category->category_name }}</option>@endforeach
                </select></label>
                <label class="mod-filter-field"><span>Availability</span><select name="availability">
                    <option value="">All statuses</option>
                    <option value="1" @selected(request('availability') === '1')>Available</option>
                    <option value="0" @selected(request('availability') === '0')>Unavailable</option>
                </select></label>
                <p class="management-filter-summary">Apply to update category and availability.</p>
                <button class="button button-primary" type="submit">Apply filters</button>
            </div>
        </details>
        <a class="button button-secondary mod-clear-button" href="{{ route('restaurant.menu') }}">Clear filters</a>
    </form>
    <p class="management-filter-summary" role="status">{{ $items->total() }} {{ Str::plural('item', $items->total()) }}</p>
    @if($items->isNotEmpty())
        <div class="mod-surface">
            <div class="mod-table-wrap"><table class="mod-table mod-menu-table">
                <caption class="sr-only">Menu items</caption><colgroup><col><col><col><col><col></colgroup>
                <thead><tr><th scope="col">Item</th><th scope="col">Category</th><th scope="col" class="mod-amount">Price</th><th scope="col">Availability</th><th scope="col">Actions</th></tr></thead>
                <tbody>
                    @foreach($items as $item)
                        <tr>
                            <th scope="row">@include('restaurant.partials.menu-name')</th>
                            <td>{{ $item->category->category_name }}</td>
                            <td class="mod-amount">@include('restaurant.partials.menu-price')</td>
                            <td><x-restaurant-status :name="$item->isOrderable() ? 'available' : 'unavailable'" /></td>
                            <td>@include('restaurant.partials.menu-actions', ['suffix' => 'table'])</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            <ul class="mod-menu-grid" aria-label="Menu items">
                @foreach($items as $item)
                    <li><article class="mod-menu-card"><div class="mod-menu-card-body">
                        <div class="mod-menu-card-overview"><span>{{ $item->category->category_name }}</span><x-restaurant-status :name="$item->isOrderable() ? 'available' : 'unavailable'" /></div>
                        @include('restaurant.partials.menu-name', ['card' => true])
                        <div class="mod-menu-card-actions"><div>@include('restaurant.partials.menu-price')</div>
                            @include('restaurant.partials.menu-actions', ['suffix' => 'card'])
                        </div>
                    </div></article></li>
                @endforeach
            </ul>
            <x-restaurant-pagination :records="$items" label="items" />
        </div>
    @else
        <div class="mod-empty"><x-restaurant-icon name="menu" :size="24" />
            <h2>{{ request()->hasAny(['search', 'category', 'availability']) ? 'No matching menu items' : 'No menu items yet' }}</h2>
            <p>{{ request()->hasAny(['search', 'category', 'availability']) ? 'Try another name or clear the category and availability filters.' : 'Add a menu item to make it available to the ordering workspace.' }}</p>
        </div>
    @endif
</section>

@include('restaurant.partials.menu-item-form', ['item' => null])
@foreach($items as $item)
    @include('restaurant.partials.menu-item-form')
    <x-restaurant-dialog :id="'menu-view-'.$item->id" :title="$item->name" :caption="$item->category->category_name.' · Menu item'" class="catalog-record-dialog" hide-footer>
        <div class="catalog-detail-grid">
            <section class="catalog-section"><h3>Item photo</h3>
                @include('restaurant.partials.menu-photo', ['wrapper' => 'mod-staged-photo catalog-preview'])
                <p class="muted">{{ $item->image_url ? 'Saved catalog photo' : 'No saved photo' }}</p>
            </section>
            <section class="catalog-section">
                <h3>Catalog information</h3>
                <dl class="catalog-variants catalog-properties">
                    <div><dt>Category</dt><dd>{{ $item->category->category_name }}</dd></div>
                    <div><dt>Base price</dt><dd>₱{{ number_format($item->price, 2) }}</dd></div>
                    <div><dt>Availability</dt><dd><x-restaurant-status :name="$item->isOrderable() ? 'available' : 'unavailable'" /></dd></div>
                </dl>
                <h4>Description</h4><p>{{ $item->description ?: 'No description' }}</p>
                @unless($item->category->is_active)<p class="muted">This item’s category is inactive.</p>@endunless
                <form method="POST" action="{{ route('restaurant.menu.toggle', $item) }}">
                    @csrf @method('PATCH')
                    <button class="button button-secondary" type="submit">{{ $item->is_available ? 'Mark unavailable' : 'Mark available' }}</button>
                </form>
            </section>
            @if($item->variants->isNotEmpty())
                <section class="catalog-section catalog-editor-options catalog-span">
                    <h3>Size options</h3>
                    <p class="muted">Each size uses its own price in Create Order.</p>
                    <dl class="catalog-variants">
                        @foreach($item->variants as $variant)
                            <div><dt>{{ $variant->label }}</dt><dd>₱{{ number_format($variant->price, 2) }}</dd></div>
                        @endforeach
                    </dl>
                </section>
            @endif
        </div>
        @if($item->order_items_exists || auth()->user()->isAdmin())
            <section class="catalog-section catalog-delete">
                <h3>Delete menu item</h3>
                <p class="muted">{{ $item->order_items_exists
                    ? 'This item appears in existing orders. Keep it in the catalog and mark it unavailable to stop new orders.'
                    : 'Permanently remove this item from the catalog.' }}</p>
            </section>
        @endif
        <div class="catalog-footer">
            <button class="button button-secondary" type="button" data-dialog-close>Close</button>
            @if(auth()->user()->isAdmin() && !$item->order_items_exists)
                <button class="button button-danger" type="button" data-dialog-open="menu-delete-{{ $item->id }}" data-dialog-replace>Delete item</button>
            @endif
            <button class="button button-primary" type="button" data-dialog-open="menu-edit-{{ $item->id }}" data-dialog-replace><x-restaurant-icon name="edit" :size="17" /> Edit Menu</button>
        </div>
    </x-restaurant-dialog>
    @if(auth()->user()->isAdmin() && !$item->order_items_exists)
        <x-restaurant-dialog :id="'menu-delete-'.$item->id" title="Delete menu item?" width="compact">
            <p>{{ $item->name }} will be removed from the menu.</p>
            <x-slot:footer>
                <button class="button button-secondary" type="button" data-dialog-close>Cancel</button>
                <form method="POST" action="{{ route('restaurant.menu.delete', $item) }}">@csrf @method('DELETE')
                    <button class="button button-danger" type="submit">Delete</button>
                </form>
            </x-slot:footer>
        </x-restaurant-dialog>
    @endif
@endforeach
@endsection
