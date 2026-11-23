@php
    $formId = $item ? 'menu-edit-'.$item->id : 'menu-create';
    $submitted = old('_menu_form') === $formId;
    $formErrors = $submitted ? $errors->getMessages() : [];
    $value = function (string $field, mixed $default = null) use ($submitted): string {
        $input = $submitted ? old($field, $default) : $default;

        return is_scalar($input) ? (string) $input : '';
    };
    $imageUrl = $item?->image_url;
@endphp

<form id="{{ $formId }}" method="POST" enctype="multipart/form-data"
    action="{{ $item ? route('restaurant.menu.update', $item) : route('restaurant.menu.store') }}">
    @csrf
    @if($item)
        @method('PATCH')
    @endif
    <input type="hidden" name="_menu_form" value="{{ $formId }}">

    @if($formErrors)
        <div class="alert alert-danger mb-4" role="alert" @if($item) tabindex="-1" autofocus @endif>
            <ul>
                @foreach($formErrors as $messages)
                    @foreach($messages as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                @endforeach
            </ul>
        </div>
    @endif

    <div class="menu-item-fields grid grid-cols-1 gap-4">
        <div class="md:col-span-2">
            <label class="form-label" for="{{ $formId }}-name">Item name</label>
            <input id="{{ $formId }}-name" name="name" class="form-control"
                value="{{ $value('name', $item?->name) }}" maxlength="150" required
                @if(isset($formErrors['name'])) aria-invalid="true" @elseif($item && !$formErrors) autofocus @endif>
        </div>

        <div class="md:col-span-2">
            <label class="form-label" for="{{ $formId }}-category">Category</label>
            <select id="{{ $formId }}-category" name="category_id" class="form-control" required
                @if(isset($formErrors['category_id'])) aria-invalid="true" @endif>
                <option value="">Choose a category</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" @selected($value('category_id', $item?->category_id) === (string) $category->id)>
                        {{ $category->category_name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="md:col-span-2">
            <label class="form-label" for="{{ $formId }}-price">Price (₱)</label>
            <input id="{{ $formId }}-price" name="price" type="number" min="0.01" max="99999999.99" step="0.01"
                class="form-control" value="{{ $value('price', $item?->price) }}" required
                @if(isset($formErrors['price'])) aria-invalid="true" @endif>
        </div>

        <div class="md:col-span-3">
            <label class="form-label" for="{{ $formId }}-description">Description <span class="text-textmuted">(optional)</span></label>
            <textarea id="{{ $formId }}-description" name="description" class="form-control" rows="2"
                @if(isset($formErrors['description'])) aria-invalid="true" @endif>{{ $value('description', $item?->description) }}</textarea>
        </div>

        <div class="md:col-span-3">
            <label class="form-label" for="{{ $formId }}-image">{{ $imageUrl ? 'Replace image' : 'Item image' }}</label>
            <div class="flex items-center gap-2">
                <span class="menu-image-frame">
                    <img data-menu-image-preview alt="Menu item preview" width="48" height="48"
                        @if($imageUrl) src="{{ $imageUrl }}" @else hidden @endif>
                    <i data-menu-image-placeholder class="ri-image-line text-xl" aria-hidden="true" @if($imageUrl) hidden @endif></i>
                </span>
                <input id="{{ $formId }}-image" name="image" type="file" class="form-control min-w-0"
                    accept=".jpg,.jpeg,.png,.bmp,.gif,.webp,.avif,.heic,.heif" data-menu-image-input
                    aria-describedby="{{ $formId }}-image-hint"
                    @if(isset($formErrors['image'])) aria-invalid="true" @endif>
            </div>
            <p id="{{ $formId }}-image-hint" class="mt-1 text-xs text-textmuted">
                @if(isset($formErrors['image']))
                    Choose the image again before submitting. Maximum 2 MB.
                @else
                    Optional. Maximum 2 MB.
                @endif
            </p>
        </div>
    </div>

    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
        <label class="flex items-center gap-2" for="{{ $formId }}-availability">
            <input type="hidden" name="is_available" value="0">
            <input id="{{ $formId }}-availability" type="checkbox" name="is_available" value="1"
                @checked($value('is_available', $item?->is_available ?? true) === '1')>
            Available for orders
        </label>

        <div class="flex flex-wrap gap-2">
            @if($item)
                <button type="button" class="ti-btn ti-btn-light" data-menu-dialog-close>Cancel</button>
            @endif
            <button type="submit" class="ti-btn ti-btn-primary" @disabled(!$item && $categories->isEmpty())>
                {{ $item ? 'Save Changes' : 'Add Item' }}
            </button>
        </div>
    </div>
</form>
