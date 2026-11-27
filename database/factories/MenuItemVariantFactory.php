<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MenuItemVariant> */
class MenuItemVariantFactory extends Factory
{
    public function definition(): array
    {
        return [
            'menu_item_id' => fn (): int => MenuItem::create([
                'category_id' => Category::create(['category_name' => fake()->unique()->word()])->id,
                'name' => fake()->words(3, true),
                'price' => 35,
                'is_available' => true,
            ])->id,
            'label' => fake()->unique()->numberBetween(12, 24).' oz',
            'price' => fake()->randomFloat(2, 36, 150),
        ];
    }
}
