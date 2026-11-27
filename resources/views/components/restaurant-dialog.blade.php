@props(['id', 'title', 'caption' => null, 'width' => null, 'reopen' => false, 'hideFooter' => false])
<dialog {{ $attributes->class(['crud-dialog']) }} id="{{ $id }}" aria-labelledby="{{ $id }}-title" @if($width) data-width="{{ $width }}" @endif @if($reopen) data-reopen @endif>
    <header class="crud-header">
        <div><h2 id="{{ $id }}-title" tabindex="-1">{{ $title }}</h2>@if($caption)<p>{{ $caption }}</p>@endif</div>
        <button class="button button-quiet icon-button" type="button" data-dialog-close aria-label="Close {{ $title }}"><x-restaurant-icon name="x" /></button>
    </header>
    <div class="crud-body">{{ $slot }}</div>
    @unless($hideFooter)<footer class="crud-footer">
        {{ $footer ?? '' }}
        @unless(isset($footer))<button class="button button-secondary" type="button" data-dialog-close>Close</button>@endunless
    </footer>@endunless
</dialog>
