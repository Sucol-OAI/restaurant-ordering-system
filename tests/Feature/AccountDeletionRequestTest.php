<?php

use App\Jobs\DeliverAccountDeletionDecision;
use App\Mail\AccountDeletionDecision;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\MenuItem;
use App\Models\User;
use App\Services\AccountDeletionMail;
use App\Services\AccountDeletionService;
use App\Services\OrderService;
use App\Services\PaymentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

test('active staff use the same password-confirmed request and withdrawal flow', function (string $role) {
    $actor = User::factory()->create(['role' => $role]);
    $reviewer = User::factory()->create(['role' => 'admin']);
    $inactive = User::factory()->create(['role' => 'admin', 'status' => 'inactive']);
    $this->actingAs($actor)->get('/profile')->assertOk()->assertSee('Request to Delete Account');
    $this->from('/profile')->post(route('account-deletion.store'), [])
        ->assertSessionHasErrorsIn('deletionRequest', 'current_password');
    $this->from('/profile')->post(route('account-deletion.store'), ['current_password' => 'incorrect'])
        ->assertSessionHasErrorsIn('deletionRequest', 'current_password')->assertSessionMissing('_old_input.current_password');
    $this->postJson(route('account-deletion.store'), ['current_password' => 'password', 'requester_id' => $reviewer->id])
        ->assertUnprocessable()->assertJsonValidationErrors('requester_id');
    $this->post(route('account-deletion.store'), ['current_password' => 'password'])
        ->assertRedirect(route('profile.edit').'#profile/security');
    $record = $actor->deletionRequests()->sole();
    expect($record->status)->toBe('pending')->and($record->reason)->toBeNull()->and($actor->fresh()->status)->toBe('active');
    expect($actor->notifications()->count())->toBe(0)->and($inactive->notifications()->count())->toBe(0);
    expect($reviewer->notifications()->sole()->event_key)->toBe('account-deletion:'.$record->id.':submitted');
    $this->post(route('account-deletion.store'), ['current_password' => 'password'])
        ->assertSessionHasErrorsIn('deletionRequest', 'request');
    $this->post(route('account-deletion.withdraw', $record))->assertRedirect();
    expect($record->fresh()->status)->toBe('withdrawn')->and($actor->fresh()->status)->toBe('active');
    $this->post(route('account-deletion.store'), ['current_password' => 'password', 'reason' => 'Private reason'])
        ->assertRedirect();
    expect($actor->deletionRequests()->count())->toBe(2);
    $this->get(route('profile.edit', ['deletion_request' => $record->id]))->assertOk()->assertSeeText('Withdrawn');
})->with(['admin', 'manager', 'cashier', User::KITCHEN_ROLE]);

test('review and own request endpoints protect identity, reason and decisions', function (string $role) {
    $owner = User::factory()->create();
    $other = User::factory()->create(['role' => $role]);
    $record = app(AccountDeletionService::class)->submit($owner, 'password', 'Confidential reason');
    $this->actingAs($other)->get(route('profile.edit', ['deletion_request' => $record->id]))->assertNotFound();
    $this->post(route('account-deletion.withdraw', $record))->assertForbidden();
    $this->get(route('account-deletion.index'))->assertForbidden();
    $this->get(route('account-deletion.show', $record))->assertForbidden();
    $this->postJson(route('account-deletion.decide', $record), ['decision' => 'approved'])->assertForbidden();
})->with(['manager', 'cashier', User::KITCHEN_ROLE]);

test('review count and notification read state are independent and terminal links stay authorized', function () {
    $owner = User::factory()->create(['role' => 'admin', 'name' => 'Requesting Admin']);
    $reviewer = User::factory()->create(['role' => 'admin']);
    $other = User::factory()->create(['role' => 'admin']);
    $record = app(AccountDeletionService::class)->submit($owner, 'password', 'Reason only visible in a detail');
    $this->actingAs($owner)->getJson(route('account-deletion.state'))->assertJsonPath('pending_count', 0);
    $this->get(route('account-deletion.show', $record))->assertForbidden();
    $this->postJson(route('account-deletion.decide', $record), ['decision' => 'rejected', 'explanation' => 'Self decision'])->assertForbidden();
    $this->actingAs($reviewer)->get(route('restaurant.users'))->assertOk()->assertSee('Account Deletion Requests, 1 pending');
    $this->get(route('account-deletion.index'))->assertSeeText($owner->name)->assertDontSeeText($record->reason);
    $this->get(route('account-deletion.show', $record))->assertSeeText($record->reason);
    $notice = $reviewer->notifications()->sole();
    $this->actingAs($other)->patchJson(route('restaurant.notifications.read', $notice), ['open' => true])->assertNotFound();
    $this->actingAs($reviewer)->getJson(route('restaurant.notifications.sync'))->assertOk()
        ->assertJsonPath('recent.0.visual_alert', false)->assertJsonPath('recent.0.alert_kind', null)
        ->assertJsonPath('recent.0.account_deletion.title', 'Account deletion requested')
        ->assertJsonMissing(['description' => $record->reason]);
    $this->patchJson(route('restaurant.notifications.read', $notice), ['open' => true])->assertOk()
        ->assertJsonPath('destination', route('restaurant.users', ['deletion_request' => $record->id]));
    $state = $this->getJson(route('account-deletion.state'))->assertJsonPath('pending_count', 1)->json('revision');
    $this->getJson(route('account-deletion.state', ['revision' => $state]))->assertJsonPath('changed', false)->assertJsonMissingPath('pending_count');
    $this->postJson(route('account-deletion.decide', $record), ['decision' => 'rejected', 'explanation' => '  '])
        ->assertUnprocessable()->assertJsonValidationErrors('explanation');
    $this->postJson(route('account-deletion.decide', $record), ['decision' => 'rejected', 'explanation' => 'Complete your shift handoff.'])
        ->assertOk()->assertJsonPath('status', 'rejected');
    $this->postJson(route('account-deletion.decide', $record), ['decision' => 'approved'])
        ->assertConflict()->assertJsonPath('status', 'rejected');
    expect($owner->fresh()->status)->toBe('active');
    $this->getJson(route('account-deletion.state', ['revision' => $state]))->assertJsonPath('pending_count', 0);
    $this->patchJson(route('restaurant.notifications.read', $notice), ['open' => true])->assertOk()
        ->assertJsonPath('destination', route('restaurant.users', ['deletion_request' => $record->id]));
    $this->get(route('account-deletion.show', $record))->assertSeeText('Complete your shift handoff.')->assertDontSee('Approve Request');
    $ownerNotice = $owner->notifications()->sole();
    $this->actingAs($owner)->patchJson(route('restaurant.notifications.read', $ownerNotice), ['open' => true])->assertOk()
        ->assertJsonPath('destination', route('profile.edit', ['deletion_request' => $record->id]).'#profile/security');
    $audit = ActivityLog::query()->where('action', 'account_deletion.rejected')->sole();
    expect($audit->actor_id)->toBe($reviewer->id)->and($audit->target_user_id)->toBe($owner->id)
        ->and($audit->actor_name)->toBe($reviewer->name)->and($audit->actor_role)->toBe('admin')
        ->and($audit->account_deletion_request_id)->toBe($record->id)
        ->and($audit->previous_status)->toBe('pending')->and($audit->resulting_status)->toBe('rejected')
        ->and($audit->description)->not->toContain($record->reason, 'Complete your shift handoff.');
    $this->post(route('account-deletion.store'), ['current_password' => 'password'])->assertRedirect();
});

test('approval revokes sessions and preserves account history with durable after-commit delivery', function () {
    config(['session.driver' => 'database', 'mail.default' => 'log']);
    Queue::fake();
    $reviewer = User::factory()->create(['role' => 'admin']);
    $owner = User::factory()->unverified()->create(['remember_token' => 'old-remember-token']);
    $record = app(AccountDeletionService::class)->submit($owner, 'password', 'Private');
    DB::table('sessions')->insert(['id' => 'isolated-staff-session', 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()]);

    DB::beginTransaction();
    try {
        $this->actingAs($reviewer)->postJson(route('account-deletion.decide', $record), ['decision' => 'approved'])
            ->assertOk()->assertJsonPath('status', 'approved');
        Queue::assertNothingPushed();
        expect($record->fresh()->email_state)->toBe('pending');
        DB::commit();
    } catch (Throwable $failure) {
        DB::rollBack();
        throw $failure;
    }

    Queue::assertPushed(DeliverAccountDeletionDecision::class, 1);
    expect($record->fresh()->email_state)->toBe('queued')->and($record->fresh()->email_recipient_verified)->toBeFalse();
    expect($owner->fresh()->status)->toBe('inactive')->and($owner->fresh()->getRememberToken())->not->toBe('old-remember-token');
    $this->assertDatabaseMissing('sessions', ['id' => 'isolated-staff-session']);
    $this->assertDatabaseHas('activity_logs', ['action' => 'staff.deactivated', 'account_outcome' => 'deactivated', 'target_user_id' => $owner->id]);
    $this->actingAs($owner->fresh())->get('/profile')->assertForbidden();
    $this->assertGuest();

    $mail = app(AccountDeletionMail::class);
    $mail->deliver($record->id);
    $mail->deliver($record->id);
    expect($record->fresh()->email_state)->toBe('logged')->and($record->fresh()->email_attempts)->toBe(1);
    expect($mail->schedule($record->id))->toBeFalse();

    $third = User::factory()->create(['role' => 'admin']);
    $this->actingAs($third)->delete(route('restaurant.users.delete', $owner))->assertSessionHasErrors('staff');
    $this->delete(route('restaurant.users.delete', $reviewer))->assertSessionHasErrors('staff');
    $this->assertModelExists($owner);
    $this->assertModelExists($reviewer);
});

test('delivery failures are actionable and do not undo approval', function () {
    config(['mail.default' => 'log']);
    $owner = User::factory()->create();
    $reviewer = User::factory()->create(['role' => 'admin']);
    $record = app(AccountDeletionService::class)->submit($owner, 'password', null);
    (new AccountDeletionDecision($record->reference()))->assertSeeInText('staff account was deactivated');
    Queue::shouldReceive('connection')->once()->with('database')->andThrow(new RuntimeException('Simulated dispatch failure'));
    $this->actingAs($reviewer)->postJson(route('account-deletion.decide', $record), ['decision' => 'approved'])->assertOk();
    expect($record->fresh()->email_state)->toBe('pending')->and($record->fresh()->email_failure)->toContain('Queue dispatch failed');
    Queue::fake();
    $this->postJson(route('account-deletion.retry-email', $record))->assertOk();
    Queue::assertPushed(DeliverAccountDeletionDecision::class, 1);

    Mail::shouldReceive('mailer')->once()->with('log')->andThrow(new RuntimeException('Simulated transport failure'));
    $mail = app(AccountDeletionMail::class);
    $mail->deliver($record->id);
    expect($record->fresh()->email_state)->toBe('failed')->and($owner->fresh()->status)->toBe('inactive');

    $this->postJson(route('account-deletion.retry-email', $record))->assertOk();
    expect($record->fresh()->email_state)->toBe('queued');
});

test('approval preserves existing paid orders and keeps staff audit events private', function () {
    Queue::fake();
    $owner = User::factory()->create();
    $reviewer = User::factory()->create(['role' => 'admin']);
    $manager = User::factory()->create(['role' => 'manager']);
    $category = Category::create(['category_name' => 'Sample meals']);
    $item = MenuItem::create(['category_id' => $category->id, 'name' => 'Sample meal', 'price' => 60, 'is_available' => true]);
    $order = app(OrderService::class)->create(['order_type' => 'takeout', 'items' => [['menu_item_id' => $item->id, 'quantity' => 1]]], $owner);
    $payment = app(PaymentService::class)->pay($order, ['payment_method' => 'cash', 'amount_received' => 60], $owner);
    $saved = [$order->fresh()->getAttributes(), $payment->fresh()->getAttributes()];

    $record = app(AccountDeletionService::class)->submit($owner, 'password', 'Do not show this private reason');
    $this->actingAs($reviewer)->postJson(route('account-deletion.decide', $record), ['decision' => 'approved'])->assertOk();

    expect([$order->fresh()->getAttributes(), $payment->fresh()->getAttributes()])->toBe($saved);
    $this->get(route('restaurant.logs'))->assertSeeText('Account deletion request approved')->assertDontSeeText('Do not show this private reason');
    $this->actingAs($manager)->get(route('restaurant.logs'))->assertOk()->assertDontSeeText('Account deletion request approved')->assertSeeText('Payment recorded');
});

test('an unverified address is recorded as unavailable outside the log mailer', function () {
    config(['mail.default' => 'array']);
    Queue::fake();
    $owner = User::factory()->unverified()->create();
    $reviewer = User::factory()->create(['role' => 'admin']);
    $record = app(AccountDeletionService::class)->submit($owner, 'password', null);
    $this->actingAs($reviewer)->postJson(route('account-deletion.decide', $record), ['decision' => 'approved'])->assertOk();
    expect($record->fresh()->email_state)->toBe('unavailable')->and($owner->fresh()->email_verified_at)->toBeNull();
    Queue::assertNothingPushed();
});

test('staff deactivation closes pending requests and reactivation preserves the saved outcome', function () {
    $cashier = User::factory()->create();
    $manager = User::factory()->create(['role' => 'manager']);
    $record = app(AccountDeletionService::class)->submit($cashier, 'password', 'Private');
    $toggle = route('restaurant.users.toggle', $cashier);
    $this->actingAs($manager)->patch($toggle, ['expected_status' => 'active'])->assertRedirect();
    expect($record->fresh()->status)->toBe('rejected')->and($record->fresh()->outcome)->toBe('independent-deactivation');
    $this->patch($toggle, ['expected_status' => 'active'])->assertConflict();
    expect($cashier->fresh()->status)->toBe('inactive');
    $this->patch($toggle, ['expected_status' => 'inactive'])->assertRedirect();
    expect($record->fresh()->status)->toBe('rejected');
    $this->actingAs($cashier)->get('/profile')->assertSeeText('Staff Accounts independently deactivated the account');
});

test('losing the alternate Admin pauses review and retains owner withdrawal', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($admin)->post(route('account-deletion.store'), ['current_password' => 'password'])
        ->assertSessionHasErrorsIn('deletionRequest', 'request');
    $this->patch(route('restaurant.users.toggle', $admin), ['expected_status' => 'active'])->assertUnprocessable();
    $this->patch(route('restaurant.users.update', $admin), ['name' => $admin->name, 'email' => $admin->email, 'role' => 'manager'])
        ->assertSessionHasErrors('staff');
    $this->delete(route('restaurant.users.delete', $admin))->assertSessionHasErrors('staff');
    $alternate = User::factory()->create(['role' => 'admin']);
    $record = app(AccountDeletionService::class)->submit($admin, 'password', null);
    $this->patch(route('restaurant.users.toggle', $alternate), ['expected_status' => 'active'])->assertRedirect();
    $this->get('/profile')->assertSeeText('No other active Admin is available');
    $this->getJson(route('account-deletion.state'))->assertJsonPath('pending_count', 0)->assertJsonPath('own.status', 'pending');
    $this->patch(route('restaurant.users.toggle', $alternate), ['expected_status' => 'inactive'])->assertRedirect();
    expect($alternate->notifications()->count())->toBe(1);
    $this->post(route('account-deletion.withdraw', $record))->assertRedirect();
    expect($record->fresh()->status)->toBe('withdrawn')->and($admin->fresh()->status)->toBe('active');
});
