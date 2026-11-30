@props(['preset', 'presets', 'from', 'to', 'parameters'])

<section class="panel admin-section admin-report-controls" aria-labelledby="report-date-range-title">
    <header class="admin-section-heading"><h2 id="report-date-range-title" {{ $heading->attributes }}>{{ $heading }}</h2></header>
    <div class="report-date-toolbar" data-report-date-toolbar>
        <form id="report-date-form" method="GET" action="{{ route('restaurant.reports') }}">
            @foreach($parameters as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}" @if($name === 'section') data-report-section @endif>
            @endforeach
            <x-restaurant-filter name="preset" label="Date preset" :all="null" :selected="old('preset', $preset)" :options="$presets" />
            <div id="report-custom-fields" data-report-dates>
                @foreach(['from' => $from, 'to' => $to] as $field => $date)
                    <div class="admin-field">
                        <label for="report-{{ $field }}">{{ ucfirst($field) }}</label>
                        <input id="report-{{ $field }}" name="{{ $field }}" type="date" value="{{ old($field, $date) }}"
                            @disabled(old('preset', $preset) !== 'custom')
                            @if($errors->has($field)) aria-invalid="true" aria-describedby="report-{{ $field }}-error" @endif>
                        @error($field)<small class="mod-field-error" id="report-{{ $field }}-error">{{ $message }}</small>@enderror
                    </div>
                @endforeach
            </div>
        </form>
        {{ $filters ?? '' }}
        <button class="button button-primary" type="submit" form="report-date-form">Apply dates</button>
    </div>
    {{ $slot }}
</section>
