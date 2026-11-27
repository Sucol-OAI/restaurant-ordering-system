@props(['id', 'title', 'subject' => null, 'action' => null, 'method' => 'PATCH', 'confirm' => null, 'cancel' => 'Go back', 'danger' => false])
<dialog class="confirmation" id="{{ $id }}" aria-labelledby="{{ $id }}-title" aria-describedby="{{ $id }}-description">
    <div class="confirmation-inner">
        <h2 id="{{ $id }}-title">{{ $title }}</h2>
        @if($subject)<p class="confirmation-subject">{{ $subject }}</p>@endif
        <p id="{{ $id }}-description">{{ $slot }}</p>
        <div class="confirmation-actions">
            <button class="button button-secondary" type="button" data-dialog-close autofocus>{{ $cancel }}</button>
            @if($action)
                <form method="POST" action="{{ $action }}">
                    @csrf
                    @if($method !== 'POST')@method($method)@endif
                    {{ $fields ?? '' }}
                    <button class="button {{ $danger ? 'button-danger' : 'button-primary' }}" type="submit">{{ $confirm }}</button>
                </form>
            @else
                {{ $controls ?? '' }}
            @endif
        </div>
    </div>
</dialog>
