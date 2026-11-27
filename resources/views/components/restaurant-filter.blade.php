@props(['name', 'label', 'options', 'all' => 'All', 'selected' => null])
<label class="mod-filter-field"><span>{{ $label }}</span><select name="{{ $name }}">
    @if($all)<option value="">{{ $all }}</option>@endif
    @foreach($options as $value => $text)<option value="{{ $value }}" @selected((string) ($selected ?? request($name)) === (string) $value)>{{ $text }}</option>@endforeach
</select></label>
