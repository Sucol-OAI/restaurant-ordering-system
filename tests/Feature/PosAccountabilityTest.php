<?php

use App\Models\ActivityLog;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\OrderActionRequest;
use App\Models\RestaurantTable;
use App\Models\User;
use App\Notifications\OrderActivityNotification;
use App\Services\OrderService;
use App\Services\RestaurantBusinessDay;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

function posOrder(User $actor, string $customer, int $guests, ?RestaurantTable $table = null): Order
{
    $variant = MenuItemVariant::factory()->create(['price' => 100]);
    $payload = [
        'customer_name' => $customer, 'customer_count' => $guests,
        'order_type' => $table ? 'dine_in' : 'takeout', 'table_selection' => $table?->orderSelection(),
        'submission_key' => (string) Str::uuid(),
        'items' => [['menu_item_id' => $variant->menu_item_id, 'quantity' => 1, 'variant_id' => $variant->id]],
    ];

    return app(OrderService::class)->create($payload, $actor);
}

test('cashier isolation covers lists, metrics, fragments, reports, receipts, notifications and direct writes', function () {
    $owner = User::factory()->create(['name' => 'Cashier One']);
    $other = User::factory()->create(['name' => 'Cashier Two']);
    $admin = User::factory()->create(['role' => 'admin']);
    $order = posOrder($owner, 'Protected completed customer', 3);
    $pending = posOrder($owner, 'Protected waiting customer', 2, RestaurantTable::factory()->create());
    $order->update(['status' => 'completed']);
    $order->payment()->create(['payment_method' => 'cash', 'amount_received' => 150, 'change_amount' => 50, 'status' => 'paid', 'paid_at' => now()]);

    // An older notification can exist in the database for the wrong recipient.
    $leak = $other->notifications()->create([
        'id' => (string) Str::uuid(), 'type' => OrderActivityNotification::class,
        'data' => ['order_id' => (string) $pending->id, 'order_number' => $pending->order_number],
        'audience_role' => 'cashier',
    ]);
    $this->actingAs($other)->get(route('dashboard'))
        ->assertViewHasAll(['sales' => 0, 'orders' => 0, 'pending' => 0, 'customers' => 0])
        ->assertDontSee($order->order_number)->assertDontSee($pending->order_number);
    $this->get(route('restaurant.orders', ['status' => 'pending']))->assertViewHas('orders', fn ($orders) => $orders->isEmpty());
    $this->get(route('restaurant.orders', ['search' => 'Protected']))->assertViewHas('counts', fn ($counts) => $counts->isEmpty());
    foreach (['restaurant.reports', 'restaurant.reports.print'] as $route) {
        $this->get(route($route, ['staff' => $owner->id, 'section' => 'payments']))
            ->assertOk()->assertViewHasAll(['paidCount' => 0, 'customers' => 0]);
    }
    $this->get(route('restaurant.tables'))->assertOk()->assertDontSee($pending->order_number);
    $this->getJson(route('workspace.revisions'))->assertJsonPath('orders', '0');
    $this->get(route('restaurant.notifications'))->assertOk()->assertDontSee($pending->order_number);
    $this->getJson(route('restaurant.notifications.sync'))->assertJsonPath('unread_count', 0);
    $this->patchJson(route('restaurant.notifications.read', $leak->id))->assertNotFound();
    $this->getJson(route('restaurant.orders.submission', ['key' => $pending->submission_key]))->assertNotFound();
    $this->get(route('restaurant.orders', ['order' => $order->id]))->assertNotFound();
    foreach (['orders', 'order-details'] as $scope) {
        $this->getJson(route('restaurant.orders', ['order' => $pending->id]), ['X-Workspace-Scope' => $scope])->assertNotFound();
    }
    $this->get(route('restaurant.orders.receipt', $order))->assertNotFound();
    $this->patchJson(route('restaurant.orders.update', $pending), ['status' => 'completed'])->assertNotFound();
    $this->postJson(route('restaurant.orders.pay', $pending), ['payment_method' => 'cash'])->assertNotFound();
    $this->postJson(route('restaurant.order-actions.store', $pending), ['action' => 'void'])->assertNotFound();
    $this->get(route('restaurant.order-actions'))->assertForbidden();
    $this->get(route('restaurant.logs'))->assertForbidden();
    $this->get(route('restaurant.users'))->assertForbidden();

    $otherOrder = posOrder($other, 'Own cashier two order', 4);
    $this->get(route('restaurant.orders'))->assertSee($otherOrder->order_number)->assertDontSee($pending->order_number);
    $this->actingAs($owner)->get(route('restaurant.orders'))->assertSee($order->order_number)
        ->assertSee($pending->order_number)->assertDontSee($otherOrder->order_number);
    $this->get(route('restaurant.orders.receipt', $order))->assertOk();
    $this->get(route('restaurant.reports', ['staff' => $other->id]))->assertViewHasAll(['paidCount' => 1, 'customers' => 5, 'customersServed' => 3]);
    $this->get(route('restaurant.reports.print', ['section' => 'history']))->assertSee($order->order_number)
        ->assertSee($pending->order_number)->assertDontSee($otherOrder->order_number);
    $this->actingAs($admin)->get(route('dashboard'))->assertViewHasAll(['sales' => 100, 'orders' => 3, 'customers' => 9]);
    $this->get(route('restaurant.orders'))->assertSee($pending->order_number)->assertSee($otherOrder->order_number);
    $this->get(route('restaurant.logs'))->assertSee($owner->name)->assertSee($other->name);
});

test('supervisors authorize sensitive actions with their own credentials and refunds have their own business date', function () {
    $this->travelTo(now()->setDate(2026, 11, 28)->setTime(4, 0));
    $cashier = User::factory()->create();
    $manager = User::factory()->create(['role' => 'manager']);
    $admin = User::factory()->create(['role' => 'admin']);
    $order = posOrder($cashier, 'Initial guest', 2);
    $orders = route('restaurant.orders', ['order' => $order->id]);
    $submit = route('restaurant.order-actions.store', $order);
    $this->actingAs($cashier)->get($orders)->assertOk()->assertSee('Edit order details');
    $this->patchJson(route('restaurant.orders.update', $order), ['status' => 'cancelled'])->assertForbidden();
    $this->from($orders)->post($submit, [
        'action' => 'edit', 'reason' => 'Added guests', 'customer_name' => 'Updated guest', 'customer_count' => 4,
        'notes' => 'Window seat', 'requested_by' => $admin->id,
    ])->assertSessionHasNoErrors();
    $edit = OrderActionRequest::sole();
    $editDecision = route('restaurant.order-actions.decide', $edit);
    $this->postJson($editDecision, ['decision' => 'approve', 'current_password' => 'password'])->assertForbidden();
    $this->actingAs($manager)->get(route('restaurant.order-actions'))->assertSee('Updated guest')->assertSee($cashier->name);
    $this->postJson($editDecision, ['decision' => 'approve', 'current_password' => 'wrong'])->assertUnprocessable();
    $this->post($editDecision, ['decision' => 'approve', 'current_password' => 'password', 'authorizer_id' => $admin->id])->assertSessionHasNoErrors();
    expect($order->fresh()->customer_count)->toBe(4);
    $this->post($editDecision, ['decision' => 'approve', 'current_password' => 'password'])->assertSessionHasErrors('order_action');
    $entry = ActivityLog::where('action', 'order.edited')->sole();
    expect($entry->actor_id)->toBe($manager->id)->and($entry->authorizer_id)->toBe($manager->id)
        ->and($entry->initiator_id)->toBe($cashier->id)->and($entry->order_reference)->toBe($order->order_number)
        ->and($entry->action_details['before']['customer_count'])->toBe(2);

    $this->actingAs($cashier)->post(route('restaurant.orders.pay', $order), [
        'payment_method' => 'cash', 'amount_received' => '150.00',
    ])->assertSessionHasNoErrors();
    $this->post($submit, ['action' => 'cash_discrepancy', 'reason' => 'Short count', 'counted_amount' => '95.75'])->assertSessionHasNoErrors();
    $this->post($submit, ['action' => 'void', 'reason' => 'Customer cancelled'])->assertSessionHasNoErrors();
    foreach (['cash_discrepancy', 'void'] as $action) {
        $request = OrderActionRequest::where('action', $action)->sole();
        $this->actingAs($admin)->post(route('restaurant.order-actions.decide', $request), ['decision' => 'approve', 'current_password' => 'password'])
            ->assertSessionHasNoErrors();
    }
    expect(ActivityLog::where('action', 'cash.discrepancy_recorded')->sole()->action_details['difference_cents'])->toBe(-425)
        ->and(ActivityLog::where('action', 'order.voided')->sole()->authorizer_id)->toBe($admin->id)
        ->and($order->fresh()->status)->toBe('cancelled');

    $paidDate = RestaurantBusinessDay::date()->toDateString();
    $this->travel(1)->day();
    $refundDate = RestaurantBusinessDay::date()->toDateString();
    $this->actingAs($cashier)->post($submit, ['action' => 'refund', 'reason' => 'Customer requested repayment'])->assertSessionHasNoErrors();
    $refund = OrderActionRequest::where('action', 'refund')->sole();
    $refundDecision = route('restaurant.order-actions.decide', $refund);
    $this->actingAs($admin)->postJson($refundDecision, ['decision' => 'approve', 'current_password' => 'password'])->assertUnprocessable()
        ->assertJsonValidationErrors('refund_verified');
    $this->post($refundDecision, ['decision' => 'approve', 'current_password' => 'password', 'refund_verified' => '1'])->assertSessionHasNoErrors();
    expect(ActivityLog::where('action', 'payment.refunded')->sole()->initiator_id)->toBe($cashier->id);
    $this->get(route('restaurant.orders.receipt', $order))->assertOk()->assertSee('Refunded')->assertSee('₱100.00');
    $this->get(route('restaurant.logs'))->assertOk()->assertSee('Short count')->assertSee('Reviewed by')->assertSee('₱-4.25');
    $this->get(route('restaurant.reports', ['from' => $paidDate]))->assertViewHasAll(['paidCount' => 1, 'refundCount' => 0]);
    $this->actingAs($cashier)->get(route('restaurant.reports.print', ['from' => $refundDate]))
        ->assertViewHasAll(['paidCount' => 0, 'refundCount' => 1])->assertSee('Net sales');
});

test('terminal polling does not extend inactivity and an old account context cannot use a new session', function () {
    config(['session.pos_idle_seconds' => 60]);
    $cashier = User::factory()->create();
    $admin = User::factory()->create(['role' => 'admin']);
    $this->post(route('login'), ['email' => $cashier->email, 'password' => 'password', 'remember' => '1'])
        ->assertRedirect(route('dashboard'))->assertCookieMissing(Auth::guard('web')->getRecallerName());
    $this->withCredentials();
    $context = [
        'X-Workspace-Account' => (string) $cashier->id,
        'X-Workspace-Role' => 'cashier',
        'X-Workspace-Session' => hash('sha256', session()->getId()),
    ];
    $this->withCookie(session()->getName(), session()->getId())->get(route('dashboard'))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $this->travel(45)->seconds();
    $this->getJson(route('workspace.revisions'), $context)->assertOk();
    $this->getJson(route('terminal.status'), $context)->assertNoContent();
    $this->travel(16)->seconds();
    $this->getJson(route('terminal.status'), $context)->assertUnauthorized();
    $this->assertGuest();
    $this->post(route('login'), ['email' => $admin->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
    $this->withCookie(session()->getName(), session()->getId())->getJson(route('terminal.status'), $context)->assertForbidden();
    $this->post(route('logout'), ['terminal' => 'lock'])->assertRedirect(route('login'));
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('QR Ph is historical only in both create and checkout while its receipts and reports are preserved', function () {
    $cashier = User::factory()->create();
    $order = posOrder($cashier, 'Legacy payment customer', 1);
    $this->actingAs($cashier)->get(route('restaurant.orders', ['order' => $order->id, 'action' => 'pay']))
        ->assertOk()->assertDontSee('<option value="qrph" data-kind=', false);
    $variant = MenuItemVariant::factory()->create();
    $this->postJson(route('restaurant.orders.store'), [
        'order_type' => 'takeout',
        'items' => [['menu_item_id' => $variant->menu_item_id, 'quantity' => 1]],
    ])->assertUnprocessable()->assertJsonValidationErrors('customer_count');
    $this->postJson(route('restaurant.orders.store'), [
        'order_type' => 'takeout', 'customer_count' => 1, 'payment_method' => 'qrph',
        'items' => [['menu_item_id' => $variant->menu_item_id, 'quantity' => 1]],
    ])->assertUnprocessable()->assertJsonValidationErrors('payment_method');
    $this->postJson(route('restaurant.orders.pay', $order), ['payment_method' => 'qrph', 'qr_receipt_confirmed' => '1'])
        ->assertUnprocessable()->assertJsonValidationErrors('payment_method');
    expect($order->payment()->exists())->toBeFalse();
    $order->payment()->create(['payment_method' => 'qrph', 'amount_received' => 100, 'status' => 'paid', 'paid_at' => now()]);
    $this->get(route('restaurant.orders.receipt', $order))->assertOk()->assertSee('QR Ph');
    $this->get(route('restaurant.reports', ['section' => 'payments', 'method' => 'qrph']))
        ->assertOk()->assertSee('QR Ph')->assertViewHas('paidCount', 1);
});
