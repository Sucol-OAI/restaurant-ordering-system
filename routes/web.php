<?php

use App\Http\Controllers\AccountDeletionRequestController;
use App\Http\Controllers\KitchenController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderActionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RestaurantController;
use App\Http\Controllers\RestaurantTableController;
use App\Http\Controllers\WorkspaceSyncController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login'));

Route::middleware(['auth', 'role:'.implode(',', array_keys(User::ROLE_LABELS))])->group(function () {
    Route::get('/dashboard', [RestaurantController::class, 'dashboard'])->name('dashboard');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('/myprofile', [ProfileController::class, 'myProfile'])->name('profile.myProfile');
    Route::post('/profile/deletion-requests', [AccountDeletionRequestController::class, 'store'])->name('account-deletion.store');
    Route::post('/profile/deletion-requests/{accountDeletionRequest}/withdraw', [AccountDeletionRequestController::class, 'withdraw'])->name('account-deletion.withdraw');
    Route::get('/workspace/account-deletion', [AccountDeletionRequestController::class, 'state'])->name('account-deletion.state');
    Route::get('/workspace/revisions', [WorkspaceSyncController::class, 'index'])->name('workspace.revisions');
    Route::get('/notifications', [NotificationController::class, 'index'])->name('restaurant.notifications');
    Route::patch('/notifications', [NotificationController::class, 'markAll'])->name('restaurant.notifications.read-all');
    Route::get('/notifications/sync', [NotificationController::class, 'sync'])->name('restaurant.notifications.sync');
    Route::patch('/notifications/{id}', [NotificationController::class, 'mark'])->name('restaurant.notifications.read')->whereUuid('id');
    Route::post('/notifications/{id}/alert-claim', [NotificationController::class, 'claim'])->name('restaurant.notifications.claim')->whereUuid('id');

    Route::get('/kitchen/dashboard', [KitchenController::class, 'dashboard'])->middleware('role:kitchen_staff')->name('kitchen.dashboard');
    Route::prefix('kitchen')->name('kitchen.')->middleware('role:'.implode(',', User::PREPARATION_ROLES))->group(function () {
        Route::get('/kds', [KitchenController::class, 'board'])->name('kds');
        Route::get('/reports', [RestaurantController::class, 'reports'])->name('restaurant.reports');
        Route::get('/reports/print', [RestaurantController::class, 'printReports'])->name('restaurant.reports.print');
        Route::get('/orders', [KitchenController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order:order_number}', [KitchenController::class, 'show'])->name('orders.show');
        Route::patch('/orders/{order:order_number}/preparation', [KitchenController::class, 'prepare'])->name('orders.prepare');
    });

    Route::middleware('role:admin')->group(function () {
        Route::get('/users/deletion-requests', [AccountDeletionRequestController::class, 'index'])->name('account-deletion.index');
        Route::get('/users/deletion-requests/{accountDeletionRequest}', [AccountDeletionRequestController::class, 'show'])->name('account-deletion.show');
        Route::post('/users/deletion-requests/{accountDeletionRequest}/decision', [AccountDeletionRequestController::class, 'decide'])->name('account-deletion.decide');
        Route::post('/users/deletion-requests/{accountDeletionRequest}/retry-email', [AccountDeletionRequestController::class, 'retryEmail'])->name('account-deletion.retry-email');
        Route::post('/users/{user}/password-reset', [RestaurantController::class, 'resetStaffPassword'])->name('restaurant.users.reset-password');
        Route::delete('/users/{user}', [RestaurantController::class, 'deleteUser'])->name('restaurant.users.delete');
        Route::delete('/categories/{category}', [RestaurantController::class, 'deleteCategory'])->name('restaurant.categories.delete');
        Route::delete('/tables/{table}', [RestaurantTableController::class, 'destroy'])->name('restaurant.tables.delete');
        Route::delete('/menu/{menuItem}', [RestaurantController::class, 'deleteMenu'])->name('restaurant.menu.delete');
    });

    Route::middleware('role:admin,manager')->group(function () {
        Route::get('/users', [RestaurantController::class, 'users'])->name('restaurant.users');
        Route::post('/users', [RestaurantController::class, 'saveUser'])->name('restaurant.users.store');
        Route::patch('/users/{user}', [RestaurantController::class, 'updateUser'])->name('restaurant.users.update');
        Route::patch('/users/{user}/toggle', [RestaurantController::class, 'toggleUser'])->name('restaurant.users.toggle');
        Route::get('/categories', [RestaurantController::class, 'categories'])->name('restaurant.categories');
        Route::post('/categories', [RestaurantController::class, 'saveCategory'])->name('restaurant.categories.store');
        Route::patch('/categories/{category}', [RestaurantController::class, 'updateCategory'])->name('restaurant.categories.update');
        Route::patch('/categories/{category}/toggle', [RestaurantController::class, 'toggleCategory'])->name('restaurant.categories.toggle');
        Route::post('/tables', [RestaurantTableController::class, 'store'])->name('restaurant.tables.store');
        Route::patch('/tables/{table}', [RestaurantTableController::class, 'update'])->name('restaurant.tables.update');
        Route::patch('/tables/{table}/activation', [RestaurantTableController::class, 'activation'])->name('restaurant.tables.activation');
        Route::get('/order-actions', [OrderActionController::class, 'index'])->name('restaurant.order-actions');
        Route::post('/order-actions/{orderAction}/decision', [OrderActionController::class, 'decide'])->middleware('throttle:15,1,pos-approvals')->name('restaurant.order-actions.decide');
        Route::get('/activity-logs', [RestaurantController::class, 'logs'])->name('restaurant.logs');
        Route::get('/menu', [RestaurantController::class, 'menu'])->name('restaurant.menu');
        Route::post('/menu', [RestaurantController::class, 'saveMenu'])->name('restaurant.menu.store');
        Route::patch('/menu/{menuItem}', [RestaurantController::class, 'updateMenu'])->name('restaurant.menu.update');
        Route::patch('/menu/{menuItem}/toggle', [RestaurantController::class, 'toggleMenu'])->name('restaurant.menu.toggle');
    });

    Route::middleware('role:'.implode(',', User::OFFICE_ROLES))->group(function () {
        Route::get('/tables', [RestaurantTableController::class, 'index'])->name('restaurant.tables');
        Route::get('/workspace/tables', [WorkspaceSyncController::class, 'tables'])->name('workspace.tables');
        Route::patch('/tables/{table}/status', [RestaurantTableController::class, 'status'])->name('restaurant.tables.status');
        Route::get('/reports', [RestaurantController::class, 'reports'])->name('restaurant.reports');
        Route::get('/reports/print', [RestaurantController::class, 'printReports'])->name('restaurant.reports.print');
        Route::get('/orders', [RestaurantController::class, 'orders'])->name('restaurant.orders');
        Route::post('/orders', [RestaurantController::class, 'createOrder'])->name('restaurant.orders.store');
        Route::get('/orders/submission', [RestaurantController::class, 'savedSubmission'])->name('restaurant.orders.submission');
        Route::patch('/orders/{order}', [RestaurantController::class, 'updateOrder'])->name('restaurant.orders.update');
        Route::post('/orders/{order}/payment', [RestaurantController::class, 'pay'])->name('restaurant.orders.pay');
        Route::post('/orders/{order}/actions', [OrderActionController::class, 'store'])->name('restaurant.order-actions.store');
        Route::get('/orders/{order}/receipt', [RestaurantController::class, 'receipt'])->name('restaurant.orders.receipt');
    });
});

require __DIR__.'/auth.php';
