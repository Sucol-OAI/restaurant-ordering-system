<?php

namespace Database\Seeders;

use App\Models\RestaurantTable;
use Illuminate\Database\Seeder;

class RestaurantTableSeeder extends Seeder
{
    public function run(): void
    {
        foreach (range(1, 6) as $number) {
            RestaurantTable::firstOrCreate(['label' => 'Table '.$number]);
        }
    }
}
