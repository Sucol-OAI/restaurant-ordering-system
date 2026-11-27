<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\MenuItem;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Meals', 'Drinks', 'Desserts'] as $name) {
            $c = Category::firstOrCreate(['category_name' => $name]);
        }
        $meals = Category::where('category_name', 'Meals')->first();
        $drinks = Category::where('category_name', 'Drinks')->first();
        $desserts = Category::where('category_name', 'Desserts')->first();
        foreach ([[$meals, 'Chicken Rice', 'Classic chicken rice meal', 99], [$meals, 'Beef Burger', 'Grilled beef burger', 129], [$drinks, 'Iced Tea', 'House iced tea', 35], [$desserts, 'Chocolate Cake', 'Slice of chocolate cake', 75]] as [$cat,$name,$desc,$price]) {
            MenuItem::firstOrCreate(['name' => $name], ['category_id' => $cat->id, 'description' => $desc, 'price' => $price, 'is_available' => true]);
        }
        $this->call([RestaurantTableSeeder::class, MenuItemVariantSeeder::class]);
    }
}
