<strong class="numeric">₱{{ number_format($item->price, 2) }}</strong>
@if($item->variants->isNotEmpty())<small>{{ $item->variants->count() }} {{ Str::plural('size', $item->variants->count()) }}</small>@endif
