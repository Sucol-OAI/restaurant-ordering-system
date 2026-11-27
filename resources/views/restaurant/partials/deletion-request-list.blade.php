<div data-deletion-content data-title="Account Deletion Requests" data-caption="Staff Accounts">
    <nav class="deletion-actions" aria-label="Account deletion requests">
        <a class="button button-secondary" href="{{ route('account-deletion.index') }}" data-deletion-load @unless($history) aria-current="page" @endunless>Pending</a>
        <a class="button button-secondary" href="{{ route('account-deletion.index', ['group' => 'history']) }}" data-deletion-load @if($history) aria-current="page" @endif>History</a>
        <a class="button button-secondary" href="{{ $requests->url($requests->currentPage()) }}" data-deletion-load><x-restaurant-icon name="refresh" /> Refresh</a>
    </nav>
    @if($requests->isEmpty())
        <p class="deletion-empty">{{ $history ? 'No decisions or withdrawals have been recorded.' : 'No pending requests for you to review.' }}</p>
    @else
        <ul class="deletion-list">
            @foreach($requests as $record)
                <li>
                    <div><strong>{{ $record->requester_name }}</strong>
                        <p class="muted">{{ \App\Models\User::ROLE_LABELS[$record->requester_role] }} ·
                            <time datetime="{{ $record->created_at->toIso8601String() }}">{{ \App\Services\RestaurantBusinessDay::local($record->created_at)->format('M j, Y, g:i A') }}</time></p>
                        <p><x-restaurant-status :name="$record->requester->status" /> <x-deletion-request-status :status="$record->status" /></p>
                    </div>
                    <a class="button button-secondary" href="{{ route('account-deletion.show', $record) }}" data-deletion-load>{{ $history ? 'View details' : 'Review' }}</a>
                </li>
            @endforeach
        </ul>
    @endif
    @if($requests->hasPages())
        <nav class="deletion-actions" aria-label="Request pages">
            @if($requests->previousPageUrl())<a class="button button-secondary" href="{{ $requests->previousPageUrl() }}" data-deletion-load>Previous</a>@endif
            @if($requests->nextPageUrl())<a class="button button-secondary" href="{{ $requests->nextPageUrl() }}" data-deletion-load>Next</a>@endif
        </nav>
    @endif
</div>
