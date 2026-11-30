<dl class="dash-metrics{{ isset($metricClass) ? ' '.$metricClass : '' }}" @isset($metricLabel) aria-label="{{ $metricLabel }}" @endisset>
    @foreach($metrics as [$label, $value, $description, $icon])
        <div class="dash-metric"><dt><x-restaurant-icon :name="$icon" /> {{ $label }}</dt><dd>{{ $value }}<small class="dash-metric-note">{{ $description }}</small></dd></div>
    @endforeach
</dl>
