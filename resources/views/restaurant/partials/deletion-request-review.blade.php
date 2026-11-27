@php
    $canDecide = $record->status === 'pending' && $record->requester->status === 'active';
    $title = $record->status === 'pending' ? 'Review account deletion request' : 'Account Deletion Request';
@endphp
<div data-deletion-content data-title="{{ $title }}" data-caption="{{ $record->reference() }}">
    <div data-deletion-pane="review">
        @include('restaurant.partials.deletion-request-facts', ['record' => $record, 'forReviewer' => true])
        <p class="account-hint">{{ $record->outcomeMessage() }}</p>
        @if($record->status === 'approved')
            <p><strong>Decision email</strong> · {{ match($record->email_state) {
                'pending' => 'Pending dispatch',
                'queued' => 'Queued for delivery',
                'logged' => 'Logged locally. The local mailer did not send an email.',
                'transport-accepted' => 'Accepted by the mail transport. Inbox delivery is unverified.',
                'failed' => 'Delivery attempt failed',
                default => 'A usable decision email address is unavailable. Follow up with the requester.',
            } }}</p>
            @if($record->email_failure)<p class="account-hint">{{ $record->email_failure }}</p>@endif
        @endif
        @if($canDecide)
            <p><strong>Proposed outcome</strong><br>Deactivate the account and sign out its sessions. Keep the account record, orders, payments, and Activity Trail attribution.</p>
            @if($record->requester->role === 'admin')<p class="account-hint">Approval requires an active Admin to remain after deactivation.</p>@endif
        @elseif($record->status === 'pending')
            <p class="account-hint">This account is ineligible for a decision.</p>
        @endif
        <div class="deletion-actions deletion-review-actions">
            <a class="button button-secondary" data-deletion-load href="{{ route('account-deletion.index', ['group' => $record->status === 'pending' ? 'pending' : 'history']) }}">Back to requests</a>
            @if($canDecide)
                <button class="button button-secondary" type="button" data-deletion-confirm="rejected">Reject Request</button>
                <button class="button button-danger" type="button" data-deletion-confirm="approved">Approve Request</button>
            @elseif($canRetryEmail)
                <form method="POST" action="{{ route('account-deletion.retry-email', $record) }}" data-deletion-write>
                    @csrf<button class="button button-secondary" type="submit">Retry decision email</button>
                </form>
            @endif
        </div>
    </div>
    @if($canDecide)
        @foreach(['approved' => 'Approve request?', 'rejected' => 'Reject request?'] as $decision => $heading)
            <div data-deletion-pane="{{ $decision }}" data-heading="{{ $heading }}" hidden>
                @if($decision === 'approved')
                    <p>Approving deactivates {{ $record->requester_name }}’s staff account and revokes access on all devices. Their account record and historical work will be preserved.</p>
                @else
                    <p>{{ $record->requester_name }}’s account will remain active. They will receive the decision through Notifications and My Profile.</p>
                @endif
                <form class="account-form deletion-form" method="POST" action="{{ route('account-deletion.decide', $record) }}" data-deletion-write>
                    @csrf
                    <input type="hidden" name="decision" value="{{ $decision }}">
                    <label class="account-field"><span>Decision explanation <small class="muted">{{ $decision === 'approved' ? '(optional)' : '(required)' }}</small></span>
                        <textarea name="explanation" maxlength="300" rows="3" @required($decision === 'rejected')></textarea>
                    </label>
                    <div class="deletion-actions deletion-review-actions">
                        <button class="button button-secondary" type="button" data-deletion-confirm="review">Cancel</button>
                        <button class="button {{ $decision === 'approved' ? 'button-danger' : 'button-primary' }}" type="submit">{{ $decision === 'approved' ? 'Approve and deactivate' : 'Reject Request' }}</button>
                    </div>
                </form>
            </div>
        @endforeach
    @endif
</div>
