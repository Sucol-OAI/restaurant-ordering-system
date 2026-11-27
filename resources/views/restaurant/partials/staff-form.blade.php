@php
    $formId = $user ? 'staff-edit-'.$user->id : 'record-create';
    $submitted = old('_record_form') === $formId;
    $value = fn (string $name, ?string $saved) => $submitted && is_string(old($name)) ? old($name) : $saved;
    $selectedRole = $value('role', $user?->role ?? 'cashier');
@endphp
<x-restaurant-dialog :id="$formId" :title="$user ? 'Edit Staff Account' : 'Add Staff Account'"
    :caption="$user ? 'Update staff account details.' : 'Add an account to the staff directory.'" :reopen="$submitted && $errors->any()">
    <form id="{{ $formId }}-form" class="admin-form admin-crud-form staff-editor" data-admin-crud-content="staff" method="POST"
        action="{{ $user ? route('restaurant.users.update', $user) : route('restaurant.users.store') }}">
        @csrf @if($user)@method('PATCH')@endif
        <input type="hidden" name="_record_form" value="{{ $formId }}">
        @if($submitted)<x-restaurant-errors />@endif
        <fieldset><legend>Identity</legend><div class="staff-editor-fields">
            <div class="admin-field">
                <label for="{{ $formId }}-name">Full name <span class="muted">(required)</span></label>
                <input id="{{ $formId }}-name" name="name" maxlength="255" autocomplete="name" value="{{ $value('name', $user?->name) }}" required
                @if($submitted && $errors->has('name')) aria-invalid="true" aria-describedby="{{ $formId }}-name-error" @endif>
                @if($submitted)@error('name')<small class="mod-field-error" id="{{ $formId }}-name-error">{{ $message }}</small>@enderror @endif
            </div>
            @if($user && !$canManageStaff)
                <div class="admin-field">
                    <label for="{{ $formId }}-email">Email</label>
                    <input id="{{ $formId }}-email" type="email" value="{{ $user->email }}" aria-describedby="{{ $formId }}-email-help" readonly>
                    <small id="{{ $formId }}-email-help">An administrator can change this email.</small>
                </div>
            @else
                <div class="admin-field">
                    <label for="{{ $formId }}-email">Email <span class="muted">(required)</span></label>
                    <input id="{{ $formId }}-email" name="email" type="email" autocomplete="email" value="{{ $value('email', $user?->email) }}" required
                    @if($submitted && $errors->has('email')) aria-invalid="true" aria-describedby="{{ $formId }}-email-error" @endif>
                    @if($submitted)@error('email')<small class="mod-field-error" id="{{ $formId }}-email-error">{{ $message }}</small>@enderror @endif
                </div>
            @endif
        </div></fieldset>
        <fieldset><legend>Account access</legend><div class="staff-editor-fields">
            @if(!$canManageStaff && $user)
                <div class="admin-field">
                    <label for="{{ $formId }}-role">Role</label><input id="{{ $formId }}-role" value="{{ $user->roleLabel() }}" readonly>
                </div>
            @elseif($user?->id === auth()->id())
                <input type="hidden" name="role" value="{{ $user->role }}">
                <div class="admin-field">
                    <label for="{{ $formId }}-role">Role</label>
                    <input id="{{ $formId }}-role" value="{{ $user->roleLabel() }}" aria-describedby="{{ $formId }}-role-help" readonly>
                    <small id="{{ $formId }}-role-help">Your current account role is fixed here.</small>
                </div>
            @else
                <div class="admin-field">
                    <label for="{{ $formId }}-role">Role <span class="muted">(required)</span></label>
                    <select id="{{ $formId }}-role" name="role" required @if($submitted && $errors->has('role')) aria-invalid="true" aria-describedby="{{ $formId }}-role-error" @endif>
                        @foreach(['cashier' => $roles['cashier']] + $roles as $role => $label)
                            <option value="{{ $role }}" @selected($selectedRole === $role)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @if($submitted)@error('role')<small class="mod-field-error" id="{{ $formId }}-role-error">{{ $message }}</small>@enderror @endif
                </div>
            @endif
            @unless($user)
                <div class="admin-field">
                    <label for="{{ $formId }}-password">Initial password <span class="muted">(required)</span></label>
                    <input id="{{ $formId }}-password" name="password" type="password" minlength="8" autocomplete="new-password" aria-describedby="initial-password-help{{ $submitted && $errors->has('password') ? ' '.$formId.'-password-error' : '' }}" required
                    @if($submitted && $errors->has('password')) aria-invalid="true" @endif>
                    <small class="muted" id="initial-password-help">Use at least eight characters.</small>
                    @if($submitted)@error('password')<small class="mod-field-error" id="{{ $formId }}-password-error">{{ $message }}</small>@enderror @endif
                </div>
            @endunless
        </div></fieldset>
    </form>
    <x-slot:footer>
        <button class="button button-secondary" type="button" data-dialog-close>Cancel</button>
        <button class="button button-primary" type="submit" form="{{ $formId }}-form">{{ $user ? 'Save changes' : 'Add Staff' }}</button>
    </x-slot:footer>
</x-restaurant-dialog>
