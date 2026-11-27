@props(['id', 'label', 'triggerClass' => null, 'autofocus' => false])
<div class="record-actions">
    <button @class(['button button-quiet record-actions-trigger', $triggerClass]) type="button" popovertarget="{{ $id }}" aria-controls="{{ $id }}" aria-expanded="false" aria-label="Actions for {{ $label }}" @if($autofocus) autofocus @endif>
        <x-restaurant-icon name="more-vertical" />
    </button>
    <div class="record-actions-menu" popover id="{{ $id }}" role="group" aria-label="Actions for {{ $label }}">{{ $slot }}</div>
</div>
