<?php

namespace Database\Seeders;

use App\Models\MenuItem;
use Illuminate\Database\Seeder;

class MenuItemVariantSeeder extends Seeder
{
    public function run(): void
    {
        $tea = MenuItem::where('name', 'Iced Tea')->whereRelation('category', 'category_name', 'Drinks')->first();
        if (! $tea) {
            return;
        }

        foreach (['12oz' => 35, '16oz' => 45, '22oz' => 55] as $label => $price) {
            $tea->variants()->firstOrCreate(['label' => $label], ['price' => $price]);
        }
    }
}
