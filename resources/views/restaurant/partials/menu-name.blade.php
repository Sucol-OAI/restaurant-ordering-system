<div class="mod-menu-item">
    @include('restaurant.partials.menu-photo', ['wrapper' => 'mod-menu-thumb'])
    <div>
        @if($card ?? false)<h2>@endif
        <button class="mod-record-link" type="button" data-dialog-open="menu-view-{{ $item->id }}" aria-haspopup="dialog">{{ $item->name }}</button>
        @if($card ?? false)</h2>@endif
        @if($item->description)
            @if($card ?? false)<p>{{ $item->description }}</p>
            @else<small>{{ $item->description }}</small>@endif
        @endif
    </div>
</div>
