<?php

use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\OrderActionRequest;
use App\Models\User;
use App\Services\OrderNotificationService;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

function approvalOrder(User $staff, string $state = 'pending', string $reference = 'ORD-APPROVALS-01'): Order
{
    return Order::create([
        'user_id' => $staff->id, 'order_number' => $reference, 'order_type' => 'takeout',
        'status' => $state, 'customer_name' => 'Original guest', 'customer_count' => 2,
        'subtotal' => 125, 'discount_amount' => 0, 'total_amount' => 125, 'ordered_at' => now(),
    ]);
}

test('order approval notices, decision attribution and workspace revisions follow successful commits', function () {
    $cashier = User::factory()->create(['role' => 'cashier', 'name' => 'Review Cashier']);
    $admin = User::factory()->create(['role' => 'admin']);
    $manager = User::factory()->create(['role' => 'manager']);
    $kitchen = User::factory()->create(['role' => 'kitchen_staff']);
    $inactive = User::factory()->create(['role' => 'manager', 'status' => 'inactive']);
    $order = approvalOrder($cashier);
    $desk = route('restaurant.order-actions');
    $feed = route('restaurant.notifications.sync');
    $fragment = ['X-Workspace-Scope' => 'approvals'];

    $initial = $this->actingAs($admin)->getJson($desk, $fragment)->assertOk()->assertJsonPath('changed', true)->json('revision');
    $this->getJson($feed)->assertJsonPath('pending_approval_count', 0);

    $payload = ['action' => 'edit', 'reason' => 'Guest name correction', 'customer_name' => 'New guest', 'customer_count' => 3];
    $submit = route('restaurant.order-actions.store', $order);
    $this->actingAs($cashier)->post($submit, $payload)->assertSessionHasNoErrors();
    $this->post($submit, $payload)->assertSessionHasErrors('order_action');
    $approval = OrderActionRequest::sole();
    $deepLink = route('restaurant.order-actions', ['request' => $approval->id]);
    $decision = route('restaurant.order-actions.decide', $approval);

    $this->getJson($feed)->assertJsonPath('unread_count', 0)->assertJsonMissingPath('pending_approval_count');
    foreach ([$cashier, $kitchen] as $unauthorized) {
        $this->actingAs($unauthorized)->get($deepLink)->assertForbidden();
        $this->getJson($desk, $fragment)->assertForbidden();
        $this->postJson($decision, ['decision' => 'approve', 'current_password' => 'password'])->assertForbidden();
    }
    expect($inactive->notifications()->count())->toBe(0)->and($kitchen->notifications()->count())->toBe(0);
    foreach ([$admin, $manager] as $supervisor) {
        $notice = $supervisor->notifications()->sole();
        $this->actingAs($supervisor)->getJson($feed)->assertJsonPath('pending_approval_count', 1)
            ->assertJsonPath('unread_count', 1)->assertJsonPath('recent.0.destination', $deepLink)
            ->assertJsonPath('recent.0.order_approval.title', 'Edit order details requested')
            ->assertJsonPath('recent.0.visual_alert', false)->assertJsonPath('recent.0.alert_kind', null);
        $this->patchJson(route('restaurant.notifications.read', $notice->id), ['open' => 1])
            ->assertJsonPath('destination', $deepLink);
        $this->get($deepLink)->assertOk()->assertSee('data-reopen', false)->assertSee('New guest');
        $this->getJson($feed)->assertJsonPath('unread_count', 0);
    }
    $this->actingAs($cashier)->patchJson(route('restaurant.notifications.read', $admin->notifications()->sole()->id), ['open' => 1])->assertNotFound();
    $before = $this->actingAs($admin)->getJson($desk, $fragment + ['X-Workspace-Revision' => $initial])
        ->assertOk()->assertJsonPath('changed', true)->json();
    expect($before['html'])->toContain('Review request', 'Guest name correction');
    $this->getJson($desk, $fragment + ['X-Workspace-Revision' => $before['revision']])->assertJsonPath('changed', false);

    $this->actingAs($manager)->from($desk)->post($decision, ['decision' => 'approve', 'current_password' => 'invalid-secret'])
        ->assertSessionHasErrors('current_password')->assertSessionHas('approval_review', $approval->id);
    $this->get($desk)->assertOk()->assertSee('data-reopen', false)->assertDontSee('invalid-secret');
    $this->postJson($decision, ['decision' => 'approve', 'current_password' => 'password'])->assertOk()->assertJsonPath('status', 'approved');
    $this->actingAs($admin)->postJson($decision, ['decision' => 'reject', 'current_password' => 'password'])
        ->assertConflict()->assertJsonPath('message', 'This request has already been reviewed.');
    expect($order->fresh()->customer_name)->toBe('New guest')->and($approval->fresh()->decided_by)->toBe($manager->id);
    $decisionLog = ActivityLog::where('action', 'order.edited')->sole();
    expect($decisionLog->actor_id)->toBe($manager->id)->and($decisionLog->initiator_id)->toBe($cashier->id);
    expect($cashier->notifications()->sole()->data['reviewer_id'])->toBe($manager->id);
    $this->getJson($feed)->assertJsonPath('pending_approval_count', 0);
    $this->getJson($deepLink, $fragment)->assertOk()->assertJsonPath('changed', true);
    $this->get($desk)->assertDontSee('Review request</button>', false)->assertSee('No requests awaiting review');
    $this->get(route('restaurant.order-actions', ['status' => 'approved', 'search' => 'Review Cashier']))
        ->assertOk()->assertSee('View decision')->assertSee($manager->name);
    $this->actingAs($cashier)->getJson($feed)->assertJsonPath('unread_count', 1)
        ->assertJsonPath('recent.0.order_approval.title', 'Edit order details approved')
        ->assertJsonPath('recent.0.destination', route('restaurant.orders', ['order' => $order->id]));
});

test('ready order void is unavailable and a stale void can only be rejected', function () {
    $cashier = User::factory()->create(['role' => 'cashier']);
    $admin = User::factory()->create(['role' => 'admin']);
    $order = approvalOrder($cashier);
    $ready = approvalOrder($cashier, 'ready', 'ORD-READY-APPROVAL');
    $payload = ['action' => 'void', 'reason' => 'Guest cancelled'];
    $this->actingAs($cashier)->get(route('restaurant.orders', ['order' => $ready->id]))->assertDontSee('Void order');
    $this->post(route('restaurant.order-actions.store', $ready), $payload)->assertSessionHasErrors('order_action');
    $submit = route('restaurant.order-actions.store', $order);
    $payload['submission_key'] = (string) Str::uuid();
    $this->postJson($submit, $payload)->assertCreated();
    $pending = OrderActionRequest::sole();
    $order->update(['status' => 'ready']);
    $decision = route('restaurant.order-actions.decide', $pending);
    $this->actingAs($admin)->get(route('restaurant.order-actions', ['request' => $pending->id]))
        ->assertOk()->assertSee('The order or payment no longer qualifies.');
    $this->postJson($decision, ['decision' => 'approve', 'current_password' => 'password'])->assertConflict();
    expect($pending->fresh()->status)->toBe('pending')->and($cashier->notifications()->count())->toBe(0);
    $this->postJson($decision, ['decision' => 'reject', 'current_password' => 'password'])->assertOk();
    expect($order->fresh()->status)->toBe('ready')->and($order->payment()->exists())->toBeFalse();
    $this->actingAs($cashier)->getJson(route('restaurant.notifications.sync'))
        ->assertJsonPath('recent.0.order_approval.title', 'Void order rejected')->assertJsonPath('recent.0.visual_alert', false);
    $this->postJson($submit, $payload)->assertOk()->assertJsonPath('status', 'already_submitted');
    expect(OrderActionRequest::count())->toBe(1)->and($admin->notifications()->count())->toBe(1);
});

test('approved and rejected totals use the Manila day and history paginates without discarding filters', function () {
    $this->travelTo(Carbon::parse('2026-11-30T16:15:00Z'));
    $supervisor = User::factory()->create(['role' => 'manager']);
    $cashier = User::factory()->create(['role' => 'cashier', 'name' => 'History Cashier']);
    $order = approvalOrder($cashier, reference: 'ORD-SUMMARY-01');
    foreach (range(1, 14) as $sequence) {
        OrderActionRequest::create([
            'order_id' => $order->id, 'action' => 'edit', 'status' => $sequence === 14 ? 'rejected' : 'approved',
            'requested_by' => $cashier->id, 'requester_name' => $cashier->name, 'decided_by' => $supervisor->id,
            'decided_at' => $sequence < 13 ? '2026-11-30 15:59:59' : '2026-11-30 16:00:00',
            'details' => ['reason' => 'Decision '.$sequence, 'before' => [], 'after' => []],
        ]);
    }
    $desk = route('restaurant.order-actions', ['status' => 'approved', 'search' => 'ORD-SUMMARY', 'page' => 2]);
    $this->actingAs($supervisor)->get($desk)->assertOk()->assertViewHas('totals', fn ($totals) => $totals['pending'] === 0
        && (int) $totals['approved'] === 1 && (int) $totals['rejected'] === 1)
        ->assertViewHas('requests', fn ($history) => $history->total() === 13 && $history->count() === 1)
        ->assertSee('search=ORD-SUMMARY', false)->assertSee('Decision 1')->assertDontSee('Decision 14');
});

test('a failed approval notification write rolls back the decision, order and audit entry', function () {
    $cashier = User::factory()->create(['role' => 'cashier']);
    $manager = User::factory()->create(['role' => 'manager']);
    $order = approvalOrder($cashier);
    $this->actingAs($cashier)->post(route('restaurant.order-actions.store', $order), [
        'action' => 'edit', 'reason' => 'Correct guest name', 'customer_name' => 'New guest', 'customer_count' => 3,
    ])->assertSessionHasNoErrors();
    $approval = OrderActionRequest::sole();
    $this->partialMock(OrderNotificationService::class)
        ->shouldReceive('approvalDecided')->once()->andThrow(new RuntimeException('Test failed inbox write'));
    $this->actingAs($manager)->postJson(route('restaurant.order-actions.decide', $approval), [
        'decision' => 'approve', 'current_password' => 'password',
    ])->assertServerError();
    expect($approval->fresh()->status)->toBe('pending')
        ->and($order->fresh()->customer_name)->toBe('Original guest')
        ->and(ActivityLog::where('action', 'order.edited')->count())->toBe(0)
        ->and(DatabaseNotification::where('event_key', 'order-approval:'.$approval->id.':approved')->count())->toBe(0);
});
