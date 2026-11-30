@php
    $label = \App\Models\OrderActionRequest::LABELS[$approval->action];
    $order = $approval->order;
    $details = $approval->details;
    $form = 'approval-decision-'.$approval->id;
    $isPending = $approval->status === 'pending';
    $showErrors = (int) session('approval_review') === $approval->id;
@endphp
<x-restaurant-dialog :id="'approval-review-'.$approval->id" :title="$label" :caption="$order->order_number" :reopen="$reopen" class="approval-review"
    data-approval-review="{{ $approval->id }}" data-approval-status="{{ $approval->status }}">
    <div class="approval-review-content" data-approval-content>
        <div class="approval-review-state">
            <x-restaurant-status :name="$isPending ? 'Pending review' : $approval->status" />
            @unless($isPending)
                <span class="muted">Reviewed by {{ $approval->reviewer?->name ?? 'Staff member' }} · Staff #{{ $approval->decided_by }}
                    @if($approval->decided_at) · <time datetime="{{ $approval->decided_at->toIso8601String() }}">{{ \App\Services\RestaurantBusinessDay::local($approval->decided_at)->format('M j, Y, g:i A') }}</time>@endif
                </span>
            @endunless
        </div>
        <dl class="ov-info-list approval-facts">
            <div><dt>Order</dt><dd><a class="restaurant-order-reference" href="{{ route('restaurant.orders', ['order' => $order->id]) }}">{{ $order->order_number }}</a></dd></div>
            <div><dt>Requested by</dt><dd>{{ $approval->requester_name }} · Staff #{{ $approval->requested_by }}</dd></div>
            <div><dt>Submitted</dt><dd><time datetime="{{ $approval->created_at->toIso8601String() }}">{{ \App\Services\RestaurantBusinessDay::local($approval->created_at)->format('M j, Y, g:i A') }}</time></dd></div>
            <div><dt>Current order status</dt><dd><x-restaurant-status :name="$order->status" /></dd></div>
            <div><dt>Current payment status</dt><dd><x-restaurant-status :name="$order->paymentState()" /></dd></div>
            <div><dt>Order total</dt><dd>₱{{ number_format($order->total_amount, 2) }}</dd></div>
        </dl>
        <section class="approval-detail"><h3>Reason for request</h3><p>{{ $details['reason'] }}</p></section>
        <section class="approval-detail">
            <h3>{{ $isPending ? 'What approval does' : 'Requested action' }}</h3>
            <p>{{ match ($approval->action) {
                'void' => 'Cancels the order. Any recorded payment remains separate from cancellation.',
                'edit' => 'Updates the customer details and notes shown below.',
                'refund' => 'Records the full refund already returned to the customer through the original payment method.',
                'cash_discrepancy' => 'Records the cash difference in the Activity Trail. It does not change the recorded payment.',
            } }}</p>
            @if($approval->action === 'edit' && isset($details['after']))
                <div class="approval-changes">
                    @foreach(['customer_name' => 'Customer name', 'customer_count' => 'Customer count', 'notes' => 'Notes'] as $key => $name)
                        @if(($details['before'][$key] ?? null) !== ($details['after'][$key] ?? null))
                            <section><h4>{{ $name }}</h4>
                                <dl>
                                    <div><dt>{{ $isPending ? 'Current' : 'At submission' }}</dt><dd>{{ ($isPending ? $order->{$key} : ($details['before'][$key] ?? null)) ?? '—' }}</dd></div>
                                    <div><dt>Proposed</dt><dd>{{ $details['after'][$key] ?? '—' }}</dd></div>
                                </dl>
                            </section>
                        @endif
                    @endforeach
                </div>
            @else
                <dl class="ov-info-list approval-facts">@include('restaurant.partials.order-action-impact')</dl>
            @endif
        </section>
        @if($blocker)<p class="mod-alert" data-approval-blocker role="status">{{ $blocker }}</p>@endif
    </div>
    @if($showErrors)<div id="{{ $form }}-errors"><x-restaurant-errors /></div>@endif
    @if($isPending)
        <form id="{{ $form }}" class="approval-decision" method="POST" action="{{ route('restaurant.order-actions.decide', $approval) }}" data-approval-decision>
            @csrf
            <button type="submit" disabled hidden></button>
            <label class="ov-field"><span>Supervisor password</span>
                <input type="password" name="current_password" autocomplete="current-password" required
                    @if($showErrors && $errors->has('current_password')) aria-invalid="true" aria-describedby="{{ $form }}-errors" @endif>
            </label>
            @if($approval->action === 'refund')
                <label class="approval-refund-check"><input type="checkbox" name="refund_verified" value="1"
                    @if($showErrors && $errors->has('refund_verified')) aria-invalid="true" @endif>
                    <span>I verified that the customer received the full refund through the original payment method.</span></label>
            @endif
        </form>
    @endif
    <x-slot:footer>
        <button type="button" class="button button-quiet" data-dialog-close>Close</button>
        @if($isPending)
            <button type="submit" class="button button-secondary" form="{{ $form }}" name="decision" value="reject">Reject request</button>
            <button type="submit" class="button button-primary" form="{{ $form }}" name="decision" value="approve" @disabled($blocker)>Approve request</button>
        @endif
    </x-slot:footer>
</x-restaurant-dialog>
