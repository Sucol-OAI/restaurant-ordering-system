<dl class="deletion-facts">
    @if($forReviewer)
        <div><dt>Staff account</dt><dd>{{ $record->requester_name }}</dd></div>
        <div><dt>Role at submission</dt><dd>{{ \App\Models\User::ROLE_LABELS[$record->requester_role] }}</dd></div>
        <div><dt>Account status</dt><dd><x-restaurant-status :name="$record->requester->status" /></dd></div>
    @endif
    <div><dt>Submitted</dt><dd><time datetime="{{ $record->created_at->toIso8601String() }}">{{ \App\Services\RestaurantBusinessDay::local($record->created_at)->format('M j, Y, g:i A') }}</time></dd></div>
    @if($forReviewer)<div><dt>Request status</dt><dd><x-deletion-request-status :status="$record->status" /></dd></div>@endif
    @if($record->reason || $forReviewer)
        <div><dt>Submitted reason</dt><dd>{{ $record->reason ?? 'No reason provided.' }}</dd></div>
    @endif
    @if($record->resolved_at)
        <div><dt>{{ $record->status === 'withdrawn' ? 'Withdrawn' : 'Decided' }}</dt>
            <dd><time datetime="{{ $record->resolved_at->toIso8601String() }}">{{ \App\Services\RestaurantBusinessDay::local($record->resolved_at)->format('M j, Y, g:i A') }}</time></dd></div>
        @if($forReviewer && $record->status !== 'withdrawn')
            <div><dt>Resolved by</dt><dd>{{ $record->resolver_name }}</dd></div>
        @endif
        @if($record->explanation)<div><dt>Decision explanation</dt><dd>{{ $record->explanation }}</dd></div>@endif
    @endif
</dl>
