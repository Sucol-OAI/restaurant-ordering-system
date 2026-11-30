<?php

use App\Models\User;

test('login screen can be rendered', function () {
    $response = $this->get('/login');

    $response->assertStatus(200);
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create();

    $response = $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('users can not authenticate with invalid password', function () {
    $user = User::factory()->create();

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $this->assertGuest();
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/logout');

    $this->assertGuest();
    $response->assertRedirect('/');
});

test('cashier sign in discards an intended kitchen workspace URL', function () {
    $cashier = User::factory()->create(['role' => 'cashier']);
    $this->get(route('kitchen.kds'))->assertRedirect(route('login'));
    $this->post(route('login'), ['email' => $cashier->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard'));
    $this->withCookie(session()->getName(), session()->getId())->get(route('kitchen.kds'))->assertForbidden();
});

test('manager sign in preserves an authorized intended workspace', function () {
    $manager = User::factory()->create(['role' => 'manager']);
    $this->get(route('kitchen.kds'))->assertRedirect(route('login'));
    $this->post(route('login'), ['email' => $manager->email, 'password' => 'password'])
        ->assertRedirect(route('kitchen.kds'));
});
