@props(['metrics', 'label'])

<dl {{ $attributes->class(['restaurant-summary-cards']) }} aria-label="{{ $label }}">
    @foreach($metrics as [$icon, $title, $value, $description])
        <div class="panel">
            <dt><x-restaurant-icon :name="$icon" :size="15" /><span>{{ $title }}</span></dt>
            <dd><strong>{{ $value }}</strong><small>{{ $description }}</small></dd>
        </div>
    @endforeach
</dl>
