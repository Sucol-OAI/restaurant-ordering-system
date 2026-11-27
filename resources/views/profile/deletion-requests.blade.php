@php
    $record = $latestDeletionRequest;
    $pending = $record?->status === 'pending';
    $previous = $deletionRequests->where('id', '!=', $record?->id);
@endphp

@if(session('deletionFeedback'))<p class="account-result" role="status">{{ session('deletionFeedback') }}</p>@endif
@if(session('deletionConflict'))<p class="mod-alert mod-alert-error" role="alert">{{ session('deletionConflict') }}</p>@endif

@if($record)
    <section class="account-card panel deletion-state" aria-labelledby="account-deletion-heading">
        <header>
            <div><h2 id="account-deletion-heading">Account Deletion Request</h2><p>{{ $record->reference() }}</p></div>
            <x-deletion-request-status :status="$record->status" />
        </header>
        @include('restaurant.partials.deletion-request-facts', ['record' => $record, 'forReviewer' => false])
        <p class="account-hint">{{ $record->outcomeMessage() }}</p>
        @if($pending && !$canRequestDeletion)
            <p class="account-hint">No other active Admin is available. Your request will wait for another Admin, or you can withdraw it.</p>
        @endif
        @if($pending)
            <div class="account-form-actions">
                <button type="button" class="button button-secondary" data-dialog-open="withdraw-account-deletion">Withdraw Request</button>
            </div>
        @endif
        @if($previous->isNotEmpty() || $deletionRequests->hasPages())
            <details class="deletion-history" @if(request()->has('deletion_page')) open @endif>
                <summary>Previous requests</summary>
                <ul class="deletion-list">
                    @foreach($previous as $past)
                        <li>
                            <div><strong>{{ $past->reference() }}</strong><x-deletion-request-status :status="$past->status" />
                                <time datetime="{{ $past->created_at->toIso8601String() }}">{{ \App\Services\RestaurantBusinessDay::local($past->created_at)->format('M j, Y, g:i A') }}</time></div>
                            <a class="button button-secondary" href="{{ route('profile.edit', ['deletion_request' => $past->id, 'deletion_page' => $deletionRequests->currentPage()]) }}#profile/security">View details</a>
                        </li>
                    @endforeach
                </ul>
                <x-restaurant-pagination :records="$deletionRequests->fragment('profile/security')" label="requests" />
            </details>
        @endif
    </section>
@endif

@unless($pending)
    <section class="account-danger-card account-card panel" aria-labelledby="request-deletion-heading">
        <div><h2 id="request-deletion-heading">Request to Delete Account</h2>
            <p>An Admin reviews your request. Your account stays active during review. Approval deactivates your account and revokes staff access while preserving historical records.</p>
            @unless($canRequestDeletion)
                <p id="request-deletion-restriction">Another active Admin is required before you can submit a request.</p>
            @endunless
        </div>
        <button class="button button-danger" type="button" data-dialog-open="request-account-deletion" @disabled(!$canRequestDeletion)
            @unless($canRequestDeletion) aria-describedby="request-deletion-restriction" @endunless>Request to Delete Account</button>
    </section>
@endunless

@if($canRequestDeletion || $errors->deletionRequest->any())
    <x-restaurant-dialog id="request-account-deletion" title="Request to Delete Account" width="compact" :reopen="$errors->deletionRequest->any()">
        <p>An Admin will review your request. Your account stays active during review. If approved, staff access ends and your historical work is preserved.</p>
        <x-restaurant-errors :bag="$errors->deletionRequest" />
        <form class="account-form deletion-form" id="account-deletion-form" method="POST" action="{{ route('account-deletion.store') }}" data-deletion-native-form>
            @csrf
            <label class="account-field"><span>Current password</span>
                <input name="current_password" type="password" autocomplete="current-password" maxlength="255" required autofocus
                    @if($errors->deletionRequest->has('current_password')) aria-invalid="true" @endif>
            </label>
            <label class="account-field"><span>Reason <small class="muted">(optional)</small></span>
                <textarea name="reason" maxlength="500" rows="3" @if($errors->deletionRequest->has('reason')) aria-invalid="true" @endif>{{ old('reason') }}</textarea>
            </label>
        </form>
        <x-slot:footer>
            <button class="button button-secondary" type="button" data-dialog-close>Cancel</button>
            <button class="button button-danger" form="account-deletion-form" type="submit">Submit request</button>
        </x-slot:footer>
    </x-restaurant-dialog>
@endif
@if($pending)
    <x-restaurant-dialog id="withdraw-account-deletion" title="Withdraw request?" :caption="$record->reference()" width="compact">
        <p>This request will be closed. You can submit another request when eligible.</p>
        <form id="withdraw-deletion-form" method="POST" action="{{ route('account-deletion.withdraw', $record) }}" data-deletion-native-form>@csrf</form>
        <x-slot:footer>
            <button class="button button-secondary" type="button" data-dialog-close>Cancel</button>
            <button class="button button-primary" form="withdraw-deletion-form" type="submit">Withdraw Request</button>
        </x-slot:footer>
    </x-restaurant-dialog>
@endif
@if($selectedDeletionRequest)
    <x-restaurant-dialog id="account-deletion-details" title="Account Deletion Request" :caption="$selectedDeletionRequest->reference()" width="compact" :reopen="true">
        <x-deletion-request-status :status="$selectedDeletionRequest->status" />
        @include('restaurant.partials.deletion-request-facts', ['record' => $selectedDeletionRequest, 'forReviewer' => false])
        <p class="account-hint">{{ $selectedDeletionRequest->outcomeMessage() }}</p>
    </x-restaurant-dialog>
@endif
