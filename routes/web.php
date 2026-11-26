<?php

use App\Http\Controllers\{ProfileController, RestaurantController};
use Illuminate\Support\Facades\Route;

Route::get('/', fn() => redirect()->route('login'));
Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', [RestaurantController::class, 'dashboard'])->name('dashboard');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/myprofile', [ProfileController::class, 'myProfile'])->name('profile.myProfile');
    Route::middleware('role:admin')->group(function () {
        Route::get('/users', [RestaurantController::class, 'users'])->name('restaurant.users');
        Route::post('/users', [RestaurantController::class, 'saveUser'])->name('restaurant.users.store');
        Route::patch('/users/{user}/toggle', [RestaurantController::class, 'toggleUser'])->name('restaurant.users.toggle');
        Route::get('/categories', [RestaurantController::class, 'categories'])->name('restaurant.categories');
        Route::post('/categories', [RestaurantController::class, 'saveCategory'])->name('restaurant.categories.store');
        Route::get('/reports', [RestaurantController::class, 'reports'])->name('restaurant.reports');
        Route::get('/activity-logs', [RestaurantController::class, 'logs'])->name('restaurant.logs');
    });
    Route::middleware('role:admin,manager')->group(function () {
        Route::get('/menu', [RestaurantController::class, 'menu'])->name('restaurant.menu');
        Route::post('/menu', [RestaurantController::class, 'saveMenu'])->name('restaurant.menu.store');
        Route::patch('/menu/{menuItem}', [RestaurantController::class, 'updateMenu'])->name('restaurant.menu.update');
        Route::patch('/menu/{menuItem}/toggle', [RestaurantController::class, 'toggleMenu'])->name('restaurant.menu.toggle');
    });
    Route::get('/orders', [RestaurantController::class, 'orders'])->name('restaurant.orders');
    Route::post('/orders', [RestaurantController::class, 'createOrder'])->name('restaurant.orders.store');
    Route::patch('/orders/{order}', [RestaurantController::class, 'updateOrder'])->name('restaurant.orders.update');
    Route::post('/orders/{order}/payment', [RestaurantController::class, 'pay'])->name('restaurant.orders.pay');
    Route::get('/orders/{order}/receipt', [RestaurantController::class, 'receipt'])->name('restaurant.orders.receipt');
});
require __DIR__ . '/auth.php';
