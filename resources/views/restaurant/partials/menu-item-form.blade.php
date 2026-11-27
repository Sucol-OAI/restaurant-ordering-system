@php
    $formId = $item ? 'menu-edit-'.$item->id : 'menu-create';
    $submitted = old('_menu_form') === $formId;
    $value = function (string $key, mixed $default = null) use ($submitted): string {
        $candidate = $submitted ? old($key, $default) : $default;

        return is_scalar($candidate) ? (string) $candidate : '';
    };
    $variantRows = $submitted ? (array) old('variants', []) : ($item?->variants->toArray() ?? []);
    $variantRows = array_values(array_filter($variantRows, 'is_array'));
@endphp

<x-restaurant-dialog :id="$formId" :title="$item ? 'Edit menu item' : 'Add menu item'" width="wide" :reopen="$submitted">
    <form id="{{ $formId }}-form" class="catalog-form" method="POST" enctype="multipart/form-data"
        action="{{ $item ? route('restaurant.menu.update', $item) : route('restaurant.menu.store') }}">
        @csrf
        @if($item)@method('PATCH')@endif
        <input type="hidden" name="_menu_form" value="{{ $formId }}">
        <input type="hidden" name="variants_present" value="1">
        @if($submitted)<div class="catalog-span"><x-restaurant-errors /></div>@endif
        <section class="catalog-section"><h3>Item information</h3>
            <div class="catalog-fields">
                <label class="mod-field"><span>Item name <small class="muted">(required)</small></span><input name="name" maxlength="150" value="{{ $value('name', $item?->name) }}" required></label>
                <div class="mod-form-grid">
                    <label class="mod-field"><span>Category <small class="muted">(required)</small></span><select name="category_id" required>
                        <option value="">Select a category</option>
                        @foreach($categories as $category)<option value="{{ $category->id }}" @selected($value('category_id', $item?->category_id) == $category->id)>{{ $category->category_name }}</option>@endforeach
                    </select></label>
                    <label class="mod-field"><span>Base price (₱) <small class="muted">(required)</small></span><input name="price" type="number" min="0.01" max="99999999.99" step="0.01" value="{{ $value('price', $item?->price) }}" required></label>
                </div>
                <label class="mod-field"><span>Description <small class="muted">(optional)</small></span><textarea name="description" rows="4">{{ $value('description', $item?->description) }}</textarea></label>
                <input type="hidden" name="is_available" value="0">
                <label class="mod-check"><input name="is_available" value="1" type="checkbox" @checked($value('is_available', $item?->is_available ?? true))><span>Available for orders</span></label>
            </div>
        </section>
        <section class="catalog-section"><h3>Item photo</h3>
            <div data-photo-preview>@include('restaurant.partials.menu-photo', ['wrapper' => 'mod-staged-photo catalog-preview'])</div>
            <p class="muted" data-photo-caption role="status">{{ $item?->image_url ? 'Saved photo' : 'No saved photo' }}</p>
            <label class="mod-field"><span>{{ $item?->image_url ? 'Replace image' : 'Choose image' }} <small class="muted">(optional)</small></span>
                <input name="image" type="file" accept="image/*,.heic,.heif" data-photo-input
                    aria-describedby="{{ $formId }}-image-help{{ $submitted && $errors->has('image') ? ' '.$formId.'-image-error' : '' }}"
                    @if($submitted && $errors->has('image')) aria-invalid="true" @endif>
                @if($submitted)@error('image')<small class="mod-field-error" id="{{ $formId }}-image-error">{{ $message }}</small>@enderror @endif
            </label>
            <p class="muted" id="{{ $formId }}-image-help">Choose an image up to 2 MB. The photo updates when you save.</p>
        </section>
        <section class="catalog-section catalog-span catalog-editor-options" data-variant-editor>
            <h3>Size options</h3>
            <p class="muted">Each size uses its own price in Create Order.</p>
            <p class="muted" data-variant-empty @if($variantRows !== []) hidden @endif>This item uses its base price.</p>
            <div data-variant-rows>
                @foreach($variantRows as $index => $variant)
                    <div class="catalog-variant-row" data-variant-row>
                        <label class="mod-field"><span>Size label</span><input name="variants[{{ $index }}][label]" data-variant-field="label" value="{{ is_scalar($variant['label'] ?? null) ? $variant['label'] : '' }}" maxlength="50" required></label>
                        <label class="mod-field"><span>Price (₱)</span><input name="variants[{{ $index }}][price]" data-variant-field="price" value="{{ is_scalar($variant['price'] ?? null) ? $variant['price'] : '' }}" type="number" min="0.01" max="99999999.99" step="0.01" required></label>
                        <button class="button button-quiet icon-button" type="button" data-variant-remove aria-label="Remove size"><x-restaurant-icon name="x" /></button>
                    </div>
                @endforeach
            </div>
            <template data-variant-template>
                <div class="catalog-variant-row" data-variant-row>
                    <label class="mod-field"><span>Size label</span><input data-variant-field="label" maxlength="50" required></label>
                    <label class="mod-field"><span>Price (₱)</span><input data-variant-field="price" type="number" min="0.01" max="99999999.99" step="0.01" required></label>
                    <button class="button button-quiet icon-button" type="button" data-variant-remove aria-label="Remove size"><x-restaurant-icon name="x" /></button>
                </div>
            </template>
            <button class="button button-secondary" type="button" data-variant-add><x-restaurant-icon name="plus" /> Add size</button>
        </section>
    </form>
    <x-slot:footer>
        <button class="button button-secondary" type="button" data-dialog-close>Cancel</button>
        <button class="button button-primary" type="submit" form="{{ $formId }}-form">{{ $item ? 'Save Changes' : 'Add Item' }}</button>
    </x-slot:footer>
</x-restaurant-dialog>
