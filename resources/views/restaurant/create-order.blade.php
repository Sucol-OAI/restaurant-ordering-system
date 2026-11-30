@extends('layouts.restaurant')

@section('title', 'Create Order')
@section('view', 'create-order')

@section('contents')
@php
    $tableOptions = $tables->reject(fn ($table) => $table->status === 'available' && $table->active_orders_exists)->groupBy('status');
    $hasEligibleTable = isset($tableOptions['available']) || ($tableOptions['occupied'] ?? collect())->contains('active_orders_exists', false);
@endphp
<section class="mod-workspace ov-workspace ov-create-workspace">
    <header class="mod-heading"><div><h1>Create Order</h1><p>Choose menu items, add order details, and review the cart before saving.</p></div></header>
    <div class="ov-pos-layout" data-order-workspace>
        <section class="ov-catalog" aria-labelledby="ov-menu-title">
            <header class="ov-catalog-title"><h2 id="ov-menu-title">Menu</h2><p role="status" data-catalog-count>{{ $menuItems->count() }} {{ Str::plural('item', $menuItems->count()) }}</p></header>
            <div class="ov-catalog-search">
                <label class="mod-search"><x-restaurant-icon name="search" /><span class="sr-only">Search menu items</span>
                    <input type="search" placeholder="Search menu items" data-catalog-search>
                </label>
                <a class="button button-secondary ov-jump" href="#ov-cart-title" aria-label="View cart, 0 items" data-cart-jump>View cart <span data-cart-count>0</span></a>
            </div>
            <div class="ov-category-row" role="group" aria-label="Menu category">
                <button class="button button-secondary" type="button" data-catalog-category="" aria-pressed="true">All items</button>
                @foreach($menuItems->pluck('category.category_name')->unique()->sort() as $category)
                    <button class="button button-secondary" type="button" data-catalog-category="{{ $category }}" aria-pressed="false">{{ $category }}</button>
                @endforeach
            </div>
            <ul class="ov-products" aria-label="Menu items">
                @foreach($menuItems as $item)
                    @php($orderable = $item->isOrderable())
                    <li class="panel ov-product" data-product="{{ $item->id }}" data-product-name="{{ $item->name }}" data-category="{{ $item->category->category_name }}" data-availability="{{ $orderable ? 'available' : 'unavailable' }}">
                        @if($item->image_url)<div class="ov-product-photo"><img src="{{ $item->image_url }}" alt="" loading="lazy"></div>@endif
                        <div class="ov-product-body">
                            <div class="ov-product-meta"><span class="ov-category">{{ $item->category->category_name }}</span> <x-restaurant-status :name="$orderable ? 'available' : 'unavailable'" /></div>
                            <h3>{{ $item->name }}</h3>
                            @if($item->description)<p class="ov-product-description">{{ $item->description }}</p>@endif
                            <label class="ov-field" @if($item->variants->isEmpty()) hidden @endif><span class="sr-only">Size for {{ $item->name }}</span><select data-product-size @disabled(!$orderable)>
                                <option value="" data-price="{{ $item->price }}">Standard · ₱{{ number_format($item->price, 2) }}</option>
                                @foreach($item->variants as $variant)<option value="{{ $variant->id }}" data-price="{{ $variant->price }}">{{ $variant->label }} · ₱{{ number_format($variant->price, 2) }}</option>@endforeach
                            </select></label>
                            <div class="ov-product-foot"><strong class="numeric" data-product-price>₱{{ number_format($item->price, 2) }}</strong>
                                <button class="button button-secondary" type="button" data-cart-add @disabled(!$orderable) aria-label="Add {{ $item->name }}"><x-restaurant-icon name="plus" :size="16" /> Add</button>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="mod-empty ov-empty" data-catalog-empty @if($menuItems->isNotEmpty()) hidden @endif>
                @if($menuItems->isEmpty())
                    <x-restaurant-icon name="menu" /><h3>No menu items yet</h3><p>Ask an Admin or Manager to set up the ordering menu.</p>
                @else
                    <x-restaurant-icon name="search" /><h3>No matching menu items</h3><p>Try a different search or view all categories.</p>
                    <button class="button button-secondary" type="button" data-catalog-clear>Clear filters</button>
                @endif
            </div>
        </section>

        <aside class="panel ov-cart" aria-labelledby="ov-cart-title">
            <form method="POST" action="{{ route('restaurant.orders.store') }}" data-order-form
                data-submission-lookup="{{ route('restaurant.orders.submission') }}"
                data-draft-key="{{ hash('sha256', csrf_token()) }}" data-validation-retry="{{ session()->hasOldInput() ? 'true' : 'false' }}"
                data-old-items="{{ json_encode(array_values((array) old('items', [])), JSON_THROW_ON_ERROR) }}">
                @csrf
                <input type="hidden" name="submission_key" value="{{ old('submission_key', (string) Str::uuid()) }}">
                <header class="ov-cart-head">
                    <div><h2 id="ov-cart-title" tabindex="-1">Order cart</h2><p class="mod-muted" data-cart-summary role="status">0 items</p></div>
                    <button class="button button-quiet ov-delete-cart" type="button" data-dialog-open="clear-order-cart" data-cart-clear disabled><x-restaurant-icon name="trash" /> Delete cart</button>
                </header>
                <x-restaurant-errors />
                <section class="ov-create-section" aria-labelledby="order-info-title">
                    <h3 id="order-info-title">Order information</h3>
                    <fieldset class="ov-choice-group"><legend>Order type</legend><div class="ov-choices">
                        <label><input type="radio" name="order_type" value="dine_in" @checked(old('order_type', 'dine_in') === 'dine_in')> Dine-in</label>
                        <label><input type="radio" name="order_type" value="takeout" @checked(old('order_type') === 'takeout')> Takeout</label>
                        </div>
                    </fieldset>
                    <label class="ov-field"><span>Customer name <small class="muted">(optional)</small></span><input name="customer_name" maxlength="120" placeholder="Walk-in" value="{{ old('customer_name') }}"></label>
                    <label class="ov-field" data-table-assignment><span>Dine-in table <small class="muted">(required)</small></span>
                        <select name="table_selection" data-table-feed="{{ route('workspace.tables') }}" aria-describedby="order-table-help{{ $errors->has('table_selection') ? ' order-table-error' : '' }}" @if($errors->has('table_selection')) aria-invalid="true" @endif>
                            <option value="">{{ $hasEligibleTable ? 'Select a table' : 'No tables can accept an order' }}</option>
                            @foreach(['available', 'occupied', 'inactive'] as $status)
                                @if(isset($tableOptions[$status]))
                                    <optgroup label="{{ ucfirst($status) }}">
                                        @foreach($tableOptions[$status] as $table)
                                            @php($blocked = $status === 'inactive' || $table->active_orders_exists)
                                            <option value="{{ $table->orderSelection() }}" @selected(!$blocked && old('table_selection') === $table->orderSelection()) @disabled($blocked)>
                                                {{ $table->label }}@if($status === 'occupied') · {{ $blocked ? 'Active order' : 'Seated party' }}@endif
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            @endforeach
                        </select><small class="mod-muted" id="order-table-help">Choose an Available table for arriving guests. Choose Seated party only for guests already at that table.</small>
                        @error('table_selection')<small id="order-table-error" class="mod-field-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="ov-field"><span>Order notes <small class="muted">(optional)</small></span><textarea name="notes" rows="2" maxlength="500" placeholder="Instructions for the whole order">{{ old('notes') }}</textarea></label>
                </section>
                <section class="ov-cart-items" aria-labelledby="cart-items-title">
                    <h3 id="cart-items-title">Selected menu items</h3>
                    <div class="ov-cart-empty" data-cart-empty><x-restaurant-icon name="orders" :size="22" /><strong>Your cart is empty</strong><p>Add an available menu item to begin.</p></div>
                    <ol class="ov-cart-lines" aria-label="Cart items" data-cart-lines></ol>
                </section>
                <details class="ov-create-section ov-payment-intent" @if(old('payment_method')) open @endif>
                    <summary>Payment information <span class="muted">(optional)</span></summary>
                    <p class="mod-muted">Prepare the amount and method here. Record payment separately after creating the order.</p>
                    @include('restaurant.partials.payment-fields', ['paymentValues' => [], 'preparation' => true])
                </details>
                <footer class="ov-cart-foot">
                    <div class="ov-inline-total"><span>Subtotal</span><span data-cart-total>₱0.00</span></div>
                    <div class="ov-inline-total"><span>Discount</span><span>₱0.00</span></div>
                    <div class="ov-inline-total ov-cart-total"><strong>Order total</strong><strong data-cart-total>₱0.00</strong></div>
                    <button class="button button-primary" type="submit" data-cart-submit>Create Order</button>
                </footer>
            </form>
        </aside>

        <template data-cart-template>
            <li class="ov-cart-line">
                <div class="ov-cart-line-heading"><div><strong data-line-name></strong><span data-line-price></span></div><strong data-line-total></strong></div>
                <p class="mod-field-error" data-line-unavailable hidden></p>
                <label class="ov-field" data-line-size><span>Size</span><select data-line-field="variant_id"></select></label>
                <div class="ov-qty-row">
                    <div class="ov-stepper">
                        <button class="ov-icon-button" type="button" data-line-quantity-step="-1" aria-label="Decrease quantity"><x-restaurant-icon name="minus" :size="17" /></button>
                        <input type="number" min="1" step="1" value="1" inputmode="numeric" aria-label="Quantity" data-line-field="quantity" required>
                        <button class="ov-icon-button" type="button" data-line-quantity-step="1" aria-label="Increase quantity"><x-restaurant-icon name="plus" :size="17" /></button>
                    </div>
                    <button class="button button-quiet ov-remove" type="button" data-line-remove>Remove</button>
                </div>
                <label class="ov-field"><span>Item instructions <small class="muted">(optional)</small></span><input maxlength="250" placeholder="Example: no ice" data-line-field="instructions"></label>
                <input type="hidden" data-line-field="menu_item_id">
            </li>
        </template>
        <template data-cart-toast>
            <div class="toast"><x-restaurant-icon name="check" />
                <div><strong data-cart-toast-title></strong><p data-cart-toast-detail></p></div>
                <button class="button button-quiet icon-button" type="button" data-dismiss-toast aria-label="Dismiss message"><x-restaurant-icon name="x" /></button>
            </div>
        </template>
    </div>
</section>
<div class="toast-region" role="status" data-cart-feedback></div>
<x-restaurant-confirmation id="clear-order-cart" title="Delete cart?" cancel="Cancel">
    Remove all selected items from this cart. Order information and notes will be kept.
    <x-slot:controls>
        <button class="button button-danger" type="button" data-cart-clear-confirm data-dialog-close>Confirm Delete</button>
    </x-slot:controls>
</x-restaurant-confirmation>
@endsection
