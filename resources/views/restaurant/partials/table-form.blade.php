@php
    $formId = $table ? 'table-edit-'.$table->id : 'record-create';
    $submitted = old('_record_form') === $formId;
    $label = $submitted && is_string(old('label')) ? old('label') : $table?->label;
@endphp
<x-restaurant-dialog :id="$formId" :title="$table ? 'Edit Table' : 'Add Table'" width="compact" :reopen="$submitted && $errors->any()">
    <form id="{{ $formId }}-form" method="POST" action="{{ $table ? route('restaurant.tables.update', $table) : route('restaurant.tables.store') }}">
        @csrf @if($table)@method('PATCH')@endif
        <input type="hidden" name="_record_form" value="{{ $formId }}">
        @if($submitted)<x-restaurant-errors />@endif
        <label class="mod-field"><span>Table number <small class="muted">(required)</small></span><input name="label" maxlength="100" autocomplete="off" value="{{ $label }}"
            aria-describedby="{{ $formId }}-label-hint{{ $submitted && $errors->has('label') ? ' '.$formId.'-label-error' : '' }}" required
            @if($submitted && $errors->has('label')) aria-invalid="true" @endif>
            <small class="muted" id="{{ $formId }}-label-hint">Use the unique number or label that staff use on the floor.</small>
            @if($submitted)@error('label')<small class="mod-field-error" id="{{ $formId }}-label-error">{{ $message }}</small>@enderror @endif
        </label>
    </form>
    <x-slot:footer>
        <button class="button button-secondary" type="button" data-dialog-close>Cancel</button>
        <button class="button button-primary" type="submit" form="{{ $formId }}-form">{{ $table ? 'Save changes' : 'Add Table' }}</button>
    </x-slot:footer>
</x-restaurant-dialog>
