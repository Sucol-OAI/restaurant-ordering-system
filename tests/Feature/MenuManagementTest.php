<?php

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\User;
use App\Services\ImageUploadService;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('admins and managers can create and edit menu items with images', function (string $role) {
    $disk = Storage::fake('public');
    $user = User::factory()->create(['role' => $role, 'status' => 'active']);
    $category = Category::create(['category_name' => 'Mains']);
    $otherCategory = Category::create(['category_name' => 'Specials']);
    $menuUrl = route('restaurant.menu');

    $this->actingAs($user)
        ->from($menuUrl)
        ->post(route('restaurant.menu.store'), [
            'category_id' => $category->id,
            'name' => 'Chicken Adobo',
            'price' => '149.50',
            'is_available' => '1',
            'image' => UploadedFile::fake()->image('adobo.png'),
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect($menuUrl);

    $menuItem = MenuItem::sole();
    $originalImage = $menuItem->image;

    expect($originalImage)->toStartWith('menu-items/');
    expect($menuItem->image_url)->toBe($disk->url($originalImage));
    $disk->assertExists($originalImage);

    $this->from($menuUrl)
        ->patch(route('restaurant.menu.update', $menuItem), [
            'category_id' => $otherCategory->id,
            'name' => 'Pork Adobo',
            'description' => 'Served with rice',
            'price' => '159.75',
            'is_available' => '0',
            'image' => UploadedFile::fake()->image('pork-adobo.jpg'),
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect($menuUrl);

    $menuItem->refresh();

    expect($menuItem->category_id)->toBe($otherCategory->id)
        ->and($menuItem->name)->toBe('Pork Adobo')
        ->and($menuItem->description)->toBe('Served with rice')
        ->and($menuItem->price)->toBe('159.75')
        ->and($menuItem->is_available)->toBeFalse()
        ->and($menuItem->image)->toStartWith('menu-items/')->not->toBe($originalImage)
        ->and($menuItem->image_url)->toBe($disk->url($menuItem->image));
    $disk->assertExists($menuItem->image);
    $disk->assertMissing($originalImage);

    $this->from($menuUrl)
        ->patch(route('restaurant.menu.toggle', $menuItem))
        ->assertRedirect($menuUrl);

    expect($menuItem->refresh()->is_available)->toBeTrue();
})->with(['admin', 'manager']);

test('menu item images are optional and can be added or kept on edit', function () {
    $disk = Storage::fake('public');
    $user = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    $category = Category::create(['category_name' => 'Mains']);
    $menuUrl = route('restaurant.menu');

    $this->actingAs($user)
        ->from($menuUrl)
        ->post(route('restaurant.menu.store'), [
            'category_id' => $category->id,
            'name' => 'Chicken Adobo',
            'price' => '149.50',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect($menuUrl);

    $menuItem = MenuItem::sole();
    expect($menuItem->image)->toBeNull();
    expect($menuItem->image_url)->toBeNull();

    $this->from($menuUrl)
        ->post(route('restaurant.menu.update', $menuItem), [
            '_method' => 'PATCH',
            'image' => UploadedFile::fake()->image('adobo.png'),
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect($menuUrl);

    $menuItem->refresh();
    $image = $menuItem->image;
    expect($image)->toStartWith('menu-items/');
    expect($menuItem->name)->toBe('Chicken Adobo');

    $this->from($menuUrl)
        ->patch(route('restaurant.menu.update', $menuItem), ['price' => '175.00'])
        ->assertSessionHasNoErrors()
        ->assertRedirect($menuUrl);

    $menuItem->refresh();
    expect($menuItem->price)->toBe('175.00')->and($menuItem->image)->toBe($image);
    $disk->assertExists($image);
});

test('invalid uploads leave menu items and stored images intact', function () {
    $disk = Storage::fake('public');
    $user = User::factory()->create(['role' => 'manager', 'status' => 'active']);
    $category = Category::create(['category_name' => 'Mains']);
    $image = 'menu-items/original.png';
    $disk->put($image, 'stored image');
    $menuItem = $category->menuItems()->create(['name' => 'Chicken Adobo', 'price' => '149.50', 'image' => $image]);

    $this->actingAs($user)
        ->postJson(route('restaurant.menu.store'), [
            'category_id' => $category->id,
            'name' => 'Sisig',
            'price' => '199.50',
            'image' => UploadedFile::fake()->create('document.txt', 1, 'text/plain'),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('image');

    $this->patchJson(route('restaurant.menu.update', $menuItem), [
        'name' => 'Pork Adobo',
        'image' => UploadedFile::fake()->image('large.png')->size(2049),
    ])->assertUnprocessable()->assertJsonValidationErrors('image');

    expect(MenuItem::count())->toBe(1);
    expect($menuItem->refresh()->name)->toBe('Chicken Adobo')->and($menuItem->image)->toBe($image);
    expect($disk->allFiles())->toBe([$image]);
});

test('a failed menu item write discards the new image and keeps the previous image', function () {
    $disk = Storage::fake('public');
    $category = Category::create(['category_name' => 'Mains']);
    $image = 'menu-items/original.png';
    $disk->put($image, 'stored image');
    $menuItem = $category->menuItems()->create(['name' => 'Chicken Adobo', 'price' => '149.50', 'image' => $image]);

    expect(fn () => app(ImageUploadService::class)->save(
        $menuItem,
        ['category_id' => $category->id + 1],
        UploadedFile::fake()->image('replacement.png'),
        'image',
        'menu-items',
    ))->toThrow(QueryException::class);

    expect($menuItem->refresh()->category_id)->toBe($category->id)->and($menuItem->image)->toBe($image);
    expect($disk->allFiles())->toBe([$image]);
});

test('rolling back a menu item image update restores the previous image', function () {
    $disk = Storage::fake('public');
    $category = Category::create(['category_name' => 'Mains']);
    $image = 'menu-items/original.png';
    $disk->put($image, 'stored image');
    $menuItem = $category->menuItems()->create(['name' => 'Chicken Adobo', 'price' => '149.50', 'image' => $image]);

    expect(fn () => $menuItem->getConnection()->transaction(function () use ($disk, $menuItem, $image): void {
        app(ImageUploadService::class)->save(
            $menuItem,
            ['name' => 'Pork Adobo'],
            UploadedFile::fake()->image('replacement.png'),
            'image',
            'menu-items',
        );

        expect($menuItem->image)->not->toBe($image);
        $disk->assertExists([$image, $menuItem->image]);

        throw new DomainException('Roll back the image update.');
    }))->toThrow(DomainException::class);

    expect($menuItem->refresh()->name)->toBe('Chicken Adobo')->and($menuItem->image)->toBe($image);
    expect($disk->allFiles())->toBe([$image]);
});

test('cashiers and inactive users cannot change menu items', function (string $role, string $status) {
    $user = User::factory()->create(['role' => $role, 'status' => $status]);
    $category = Category::create(['category_name' => 'Mains']);
    $menuItem = $category->menuItems()->create(['name' => 'Chicken Adobo', 'price' => '149.50']);

    $this->actingAs($user)->post(route('restaurant.menu.store'))->assertForbidden();
    $this->actingAs($user)->patch(route('restaurant.menu.update', $menuItem), ['name' => 'Pork Adobo'])->assertForbidden();
    $this->actingAs($user)->patch(route('restaurant.menu.toggle', $menuItem))->assertForbidden();

    expect(MenuItem::count())->toBe(1);
    expect($menuItem->refresh()->name)->toBe('Chicken Adobo')->and($menuItem->is_available)->toBeTrue();
})->with([
    'active cashier' => ['cashier', 'active'],
    'inactive manager' => ['manager', 'inactive'],
    'inactive admin' => ['admin', 'inactive'],
]);

test('only Admin can create a Manager account', function () {
    $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    $usersUrl = route('restaurant.users');
    $staff = [
        'name' => 'Restaurant Manager',
        'email' => 'manager@example.com',
        'password' => 'password',
        'role' => 'manager',
    ];

    $this->actingAs($admin)
        ->from($usersUrl)
        ->post(route('restaurant.users.store'), $staff)
        ->assertSessionHasNoErrors()
        ->assertRedirect($usersUrl);

    $manager = User::where('email', $staff['email'])->sole();
    expect($manager->role)->toBe('manager');

    $this->actingAs($manager)
        ->post(route('restaurant.users.store'), [...$staff, 'email' => 'other@example.com'])
        ->assertSessionHasErrors('role');
    $this->assertDatabaseMissing('users', ['email' => 'other@example.com']);
});
