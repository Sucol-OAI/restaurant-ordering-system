@props(['name', 'size' => 19, 'active' => false])

<svg {{ $attributes->class(['icon']) }} width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24"
    fill="{{ $active ? 'currentColor' : 'none' }}" stroke="{{ $active ? 'none' : 'currentColor' }}"
    stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <use href="{{ asset('restaurant-ui/icons.svg') }}#restaurant-{{ $name }}{{ $active ? '-active' : '' }}"></use>
</svg>
