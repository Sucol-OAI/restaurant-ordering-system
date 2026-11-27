<?php

use App\Models\AccountDeletionRequest;
use App\Models\MenuItemVariant;
use App\Models\RestaurantTable;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\WorkspaceRevisionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

function synchronizationOrderPayload(array $overrides = []): array
{
    $item = MenuItemVariant::factory()->create(['price' => 55]);

    return array_replace([
        'submission_key' => (string) Str::uuid(),
        'order_type' => 'takeout',
        'items' => [['menu_item_id' => $item->menu_item_id, 'variant_id' => $item->id, 'quantity' => 1]],
    ], $overrides);
}

test('order and table fragments return minimal unchanged responses and keep role boundaries', function () {
    $cashier = User::factory()->create(['role' => 'cashier']);
    $kitchen = User::factory()->create(['role' => User::KITCHEN_ROLE]);
    $table = RestaurantTable::factory()->create(['label' => 'Window service']);
    $payload = synchronizationOrderPayload(['order_type' => 'dine_in', 'table_selection' => RestaurantTable::withOccupancy()->findOrFail($table->id)->orderSelection()]);
    $order = app(OrderService::class)->create($payload, $cashier);

    $url = route('restaurant.orders', ['status' => 'pending']);
    $headers = ['X-Workspace-Scope' => 'orders'];
    $initial = $this->actingAs($cashier)->getJson($url, $headers)->assertOk()->assertJsonPath('changed', true);
    expect($initial->json('html'))->toContain($order->order_number)->not->toContain('ov-list-toolbar', '<html');
    $headers['X-Workspace-Revision'] = $initial->json('revision');
    $this->getJson($url, $headers)->assertOk()->assertJsonPath('changed', false)->assertJsonMissingPath('html');
    $this->getJson(route('restaurant.orders', ['status' => 'ready']), $headers)->assertOk()
        ->assertJsonPath('changed', true)->assertJsonMissingPath('orders');
    $this->getJson(route('restaurant.orders', ['order' => $order->id]), ['X-Workspace-Scope' => 'order-details'])
        ->assertOk()->assertJsonPath('changed', true)->assertJsonMissingPath('orders');
    $tableUrl = route('restaurant.tables');
    $tableInitial = $this->getJson($tableUrl, ['X-Workspace-Scope' => 'tables'])->assertOk();
    expect($tableInitial->json('html'))->toContain('Window service', $order->order_number)->not->toContain('<html');
    $this->getJson($tableUrl, ['X-Workspace-Scope' => 'tables', 'X-Workspace-Revision' => $tableInitial->json('revision')])
        ->assertOk()->assertJsonPath('changed', false)->assertJsonMissingPath('html');
    $this->actingAs($kitchen)->getJson($url, $headers)->assertForbidden();
    $this->getJson($tableUrl, ['X-Workspace-Scope' => 'tables'])->assertForbidden();
});

test('failed order work does not invalidate fragments and a committed payment updates detail and eligibility', function () {
    $cashier = User::factory()->create(['role' => 'cashier']);
    $order = app(OrderService::class)->create(synchronizationOrderPayload(), $cashier);
    $url = route('restaurant.orders', ['order' => $order->id, 'action' => 'pay']);
    $headers = ['X-Workspace-Scope' => 'order-details'];

    $this->actingAs($cashier);
    $before = $this->getJson($url, $headers)->assertOk();
    expect($before->json('html'))->toContain('id="record-payment-form"');
    $headers['X-Workspace-Revision'] = $before->json('revision');
    DB::beginTransaction();
    app(WorkspaceRevisionService::class)->advance('orders');
    DB::rollBack();
    $this->post(route('restaurant.orders.pay', $order), ['payment_method' => 'cash', 'amount_received' => 1])->assertSessionHasErrors('payment');
    $this->getJson($url, $headers)->assertOk()->assertJsonPath('changed', false);
    $this->post(route('restaurant.orders.pay', $order), ['payment_method' => 'cash', 'amount_received' => 100])->assertSessionHasNoErrors();
    $after = $this->getJson($url, $headers)->assertOk()->assertJsonPath('changed', true);
    expect($after->json('html'))->not->toContain('id="record-payment-form"');
    expect($order->refresh()->paymentState())->toBe('paid');
});

test('request fragments react to saved decisions and the notification revision exposes only authorized state', function () {
    $owner = User::factory()->create(['role' => 'cashier']);
    $reviewer = User::factory()->create(['role' => 'admin']);
    $headers = ['X-Workspace-Scope' => 'deletion-profile'];
    $profile = route('profile.edit');
    $notice = route('restaurant.notifications.sync', ['staff_directory' => 1, 'history_page' => 1]);
    $this->actingAs($owner);
    $before = $this->getJson($profile, $headers)->assertOk();
    $this->getJson($notice)->assertOk()->assertJsonMissingPath('deletion_revision');
    $record = app(AccountDeletionService::class)->submit($owner, 'password', 'Isolated reason');

    $headers['X-Workspace-Revision'] = $before->json('revision');
    expect($this->getJson($profile, $headers)->assertOk()->assertJsonPath('changed', true)->json('html'))->toContain('Isolated reason');
    $this->getJson(route('account-deletion.show', $record), ['X-Workspace-Scope' => 'deletion-admin'])->assertForbidden();

    $this->actingAs($reviewer);
    $initial = $this->getJson($notice)->assertOk()->assertJsonPath('unread_count', 1)->assertJsonCount(0, 'alerts');
    expect($initial->json('deletion_revision'))->toBeString();
    expect($initial->json('history_html'))->toContain('Account deletion requested', 'deletion_request='.$record->id);
    $this->getJson($notice.'&revision='.$initial->json('revision'))->assertOk()->assertJsonPath('changed', false)->assertJsonMissingPath('history_html');
    $this->patchJson(route('restaurant.notifications.read-all'))->assertOk();
    $read = $this->getJson($notice.'&revision='.$initial->json('revision'))->assertOk()->assertJsonPath('unread_count', 0);
    expect($read->json('deletion_revision'))->toBe($initial->json('deletion_revision'));

    app(AccountDeletionService::class)->resolve($reviewer, $record, 'rejected', 'Saved decision');
    $review = $this->getJson(route('account-deletion.show', $record), ['X-Workspace-Scope' => 'deletion-admin'])->assertOk();
    expect($review->json('html'))->toContain('Saved decision')->not->toContain('data-deletion-confirm="approved"');
    expect($this->actingAs($owner)->getJson($profile, $headers)->assertOk()->json('html'))->toContain('Saved decision');
});

test('request review returns not found when the bound record disappears before refresh', function () {
    $owner = User::factory()->create(['role' => 'cashier']);
    $reviewer = User::factory()->create(['role' => 'admin']);
    $record = app(AccountDeletionService::class)->submit($owner, 'password', 'Isolated reason');
    $url = route('account-deletion.show', $record);
    $headers = ['X-Workspace-Scope' => 'deletion-admin'];
    $this->actingAs($reviewer)->getJson($url, $headers)->assertOk();

    $boundRecord = clone $record;
    $record->delete();
    Route::bind('accountDeletionRequest', fn (): AccountDeletionRequest => $boundRecord);

    $this->getJson($url, $headers)->assertNotFound();
});

test('a different account role or session cannot read into an existing workspace', function () {
    $cashier = User::factory()->create(['role' => 'cashier']);
    $url = route('restaurant.notifications.sync');
    $headers = ['X-Workspace-Account' => (string) $cashier->id, 'X-Workspace-Role' => 'cashier'];
    $this->actingAs($cashier)->getJson($url, $headers)->assertOk();
    $this->getJson($url, [...$headers, 'X-Workspace-Account' => (string) ($cashier->id + 1)])->assertForbidden();
    $this->getJson($url, [...$headers, 'X-Workspace-Role' => 'manager'])->assertForbidden();
    $this->getJson($url, [...$headers, 'X-Workspace-Session' => str_repeat('0', 64)])->assertForbidden();
    $cashier->update(['status' => 'inactive']);
    $this->getJson($url, $headers)->assertForbidden();
});

test('the notification feed bounds fresh candidates and keeps stable ordering through a burst', function () {
    $cashier = User::factory()->create(['role' => 'cashier']);
    $kitchen = User::factory()->create(['role' => User::KITCHEN_ROLE]);
    $this->freezeTime();
    $payload = synchronizationOrderPayload();

    foreach (range(1, 27) as $index) {
        $order = app(OrderService::class)->create([...$payload, 'submission_key' => (string) Str::uuid()], $cashier);
        app(PaymentService::class)->pay($order, ['payment_method' => 'cash', 'amount_received' => 100], $cashier);
    }
    $ids = $kitchen->notifications()->reorder()->orderByDesc('created_at')->orderByDesc('id')->pluck('id');
    $url = route('restaurant.notifications.sync');
    $response = $this->actingAs($kitchen)->getJson($url)->assertOk()
        ->assertJsonPath('unread_count', 27)->assertJsonCount(5, 'recent')->assertJsonCount(24, 'alerts');
    expect(array_column($response->json('recent'), 'id'))->toBe($ids->take(5)->all())
        ->and(array_column($response->json('alerts'), 'id'))->toBe($ids->take(24)->all());
    $this->getJson($url.'?revision='.$response->json('revision'))->assertOk()
        ->assertJsonPath('changed', false)->assertJsonMissingPath('recent')->assertJsonMissingPath('alerts');
});
