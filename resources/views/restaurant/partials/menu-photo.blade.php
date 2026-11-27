<span class="{{ $wrapper }}" aria-hidden="true">
    @if($item?->image_url)
        <img src="{{ $item->image_url }}" alt="" loading="lazy">
    @else
        <x-restaurant-icon name="image" :size="23" />
    @endif
</span>
