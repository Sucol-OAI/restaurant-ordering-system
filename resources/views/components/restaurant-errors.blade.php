@props(['bag' => $errors])
@if($bag->any())
    <div class="mod-alert mod-alert-error" role="alert">
        @foreach($bag->all() as $message)<p>{{ $message }}</p>@endforeach
    </div>
@endif
