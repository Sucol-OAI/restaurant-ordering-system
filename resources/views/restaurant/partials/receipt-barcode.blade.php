@php
    // Numeric Code 39 patterns with start/stop guards and 10-module quiet zones.
    $patterns = [0x034, 0x121, 0x061, 0x160, 0x031, 0x130, 0x070, 0x025, 0x124, 0x064];
    $characters = [0x094, ...array_map(fn ($digit) => $patterns[(int) $digit], str_split($number)), 0x094];
    $cursor = 10;
    $bars = [];
    foreach ($characters as $pattern) {
        for ($index = 0; $index < 9; $index++) {
            $width = ($pattern & (1 << (8 - $index))) ? 3 : 1;
            if ($index % 2 === 0) {
                $bars[] = ['x' => $cursor, 'width' => $width];
            }
            $cursor += $width;
        }
        $cursor++;
    }
@endphp
<svg class="receipt-barcode" viewBox="0 0 {{ $cursor + 9 }} 35" preserveAspectRatio="none" fill="currentColor" aria-hidden="true">
    @foreach($bars as $bar)
        <rect x="{{ $bar['x'] }}" width="{{ $bar['width'] }}" height="35"/>
    @endforeach
</svg>
<p class="receipt-barcode-number">{{ $number }}</p>
