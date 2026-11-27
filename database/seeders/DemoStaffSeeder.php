<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DemoStaffSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Demo staff seeding requires a local or testing environment.');
        }

        User::firstOrCreate(['email' => 'admin@restaurant.test'], [
            'name' => 'System Admin', 'password' => Hash::make('password'), 'role' => 'admin', 'status' => 'active',
        ]);
        User::firstOrCreate(['email' => 'cashier@restaurant.test'], [
            'name' => 'Main Cashier', 'password' => Hash::make('password'), 'role' => 'cashier', 'status' => 'active',
        ]);
    }
}
