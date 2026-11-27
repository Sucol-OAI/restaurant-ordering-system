@php
    $formId = $category ? 'category-edit-'.$category->id : 'record-create';
    $submitted = old('_record_form') === $formId;
    $value = fn (string $name, ?string $saved) => $submitted && is_string(old($name)) ? old($name) : $saved;
@endphp
<x-restaurant-dialog :id="$formId" :title="$category ? 'Edit Category' : 'Add Category'" width="compact"
    :caption="$category ? 'Saved changes apply to the category and its menu assignments.' : 'Create a group for related dishes and drinks.'" :reopen="$submitted && $errors->any()">
    <form id="{{ $formId }}-form" class="category-editor" method="POST" action="{{ $category ? route('restaurant.categories.update', $category) : route('restaurant.categories.store') }}">
        @csrf @if($category)@method('PATCH')@endif
        <input type="hidden" name="_record_form" value="{{ $formId }}">
        @if($submitted)<x-restaurant-errors />@endif
        <label class="mod-field"><span>Category name <small class="muted">(required)</small></span><input name="category_name" maxlength="100" value="{{ $value('category_name', $category?->category_name) }}" required
            @if($submitted && $errors->has('category_name')) aria-invalid="true" aria-describedby="{{ $formId }}-name-error" @endif>
            @if($submitted)@error('category_name')<small class="mod-field-error" id="{{ $formId }}-name-error">{{ $message }}</small>@enderror @endif
        </label>
        <label class="mod-field"><span>Description <small class="muted">(optional)</small></span><textarea name="description" rows="3"
            @if($submitted && $errors->has('description')) aria-invalid="true" aria-describedby="{{ $formId }}-description-error" @endif>{{ $value('description', $category?->description) }}</textarea>
            @if($submitted)@error('description')<small class="mod-field-error" id="{{ $formId }}-description-error">{{ $message }}</small>@enderror @endif
        </label>
    </form>
    <x-slot:footer>
        <button class="button button-secondary" type="button" data-dialog-close>Cancel</button>
        <button class="button button-primary" type="submit" form="{{ $formId }}-form">{{ $category ? 'Save changes' : 'Add Category' }}</button>
    </x-slot:footer>
</x-restaurant-dialog>
