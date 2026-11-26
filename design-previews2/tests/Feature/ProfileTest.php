<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('profile page is displayed', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get('/profile');

    $response->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/profile', [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $user->refresh();

    $this->assertSame('Test User', $user->name);
    $this->assertSame('test@example.com', $user->email);
    $this->assertNull($user->email_verified_at);
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch('/profile', [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/profile');

    $this->assertNotNull($user->refresh()->email_verified_at);
});

test('users can upload a profile image by itself and replace it later', function () {
    $disk = Storage::fake('public');
    $user = User::factory()->create();

    expect($user->profile_image_url)->toBeNull();

    $this->actingAs($user)->post('/profile', [
        '_method' => 'PATCH',
        'profile_image' => UploadedFile::fake()->image('first.png'),
    ])->assertSessionHasNoErrors()->assertRedirect('/profile');

    $first = $user->fresh();
    expect($first->profile_image_path)->toStartWith('profile-images/');
    expect($first->profile_image_url)->toBe($disk->url($first->profile_image_path));
    expect($first->name)->toBe($user->name);
    expect($first->email)->toBe($user->email);
    expect($first->email_verified_at)->not->toBeNull();
    $disk->assertExists($first->profile_image_path);

    $this->patch('/profile', [
        'name' => 'Updated Name',
        'email' => $user->email,
    ])->assertSessionHasNoErrors()->assertRedirect('/profile');

    expect($user->fresh()->profile_image_path)->toBe($first->profile_image_path);
    $disk->assertExists($first->profile_image_path);

    $this->post('/profile', [
        '_method' => 'PATCH',
        'email' => 'updated@example.com',
        'profile_image' => UploadedFile::fake()->image('replacement.png'),
    ])->assertSessionHasNoErrors()->assertRedirect('/profile');

    $updated = $user->fresh();
    expect($updated->profile_image_path)->not->toBe($first->profile_image_path);
    expect($updated->name)->toBe('Updated Name');
    expect($updated->email)->toBe('updated@example.com');
    expect($updated->email_verified_at)->toBeNull();
    $disk->assertExists($updated->profile_image_path);
    $disk->assertMissing($first->profile_image_path);
});

test('profile image uploads reject invalid files', function (Closure $file) {
    $disk = Storage::fake('public');
    $user = User::factory()->create();

    $this->actingAs($user)->from('/profile')->post('/profile', [
        '_method' => 'PATCH',
        'profile_image' => $file(),
    ])->assertSessionHasErrors('profile_image')->assertRedirect('/profile');

    expect($user->fresh()->profile_image_path)->toBeNull();
    expect($disk->allFiles())->toBeEmpty();
})->with([
    'non-image' => fn () => UploadedFile::fake()->create('document.pdf'),
    'oversized image' => fn () => UploadedFile::fake()->image('large.png')->size(2049),
]);

test('a profile image upload preserves an email changed by another request', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    $this->actingAs($user);

    $user->fresh()->forceFill([
        'email' => 'new-email@example.com',
        'email_verified_at' => now(),
    ])->save();

    $this->post('/profile', [
        '_method' => 'PATCH',
        'email' => $user->email,
        'profile_image' => UploadedFile::fake()->image('profile.png'),
    ])->assertSessionHasNoErrors()->assertRedirect('/profile');

    $updated = $user->fresh();
    expect($updated->email)->toBe('new-email@example.com');
    expect($updated->email_verified_at)->not->toBeNull();
});

test('user can delete their account', function () {
    $disk = Storage::fake('public');
    $user = User::factory()->create();

    $this->actingAs($user)->post('/profile', [
        '_method' => 'PATCH',
        'profile_image' => UploadedFile::fake()->image('profile.png'),
    ])->assertSessionHasNoErrors();
    $path = $user->fresh()->profile_image_path;
    $disk->assertExists($path);

    $response = $this
        ->actingAs($user)
        ->delete('/profile', [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect('/');

    $this->assertGuest();
    $this->assertNull($user->fresh());
    $disk->assertMissing($path);
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from('/profile')
        ->delete('/profile', [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrorsIn('userDeletion', 'password')
        ->assertRedirect('/profile');

    $this->assertNotNull($user->fresh());
});
