<?php

test('public registration has no screen', function () {
    $response = $this->get('/register');

    $response->assertNotFound();
});

test('guests cannot create a staff account through public registration', function () {
    $response = $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertGuest();
    $response->assertNotFound();
    $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
});
