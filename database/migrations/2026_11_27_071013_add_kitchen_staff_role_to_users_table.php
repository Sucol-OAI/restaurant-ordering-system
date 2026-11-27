<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->changeRoles(['admin', 'cashier', 'manager', 'kitchen_staff']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('users')->where('role', 'kitchen_staff')->exists()) {
            throw new RuntimeException('Reassign Kitchen Staff accounts explicitly before rolling back the kitchen role.');
        }

        $this->changeRoles(['admin', 'cashier', 'manager']);
    }

    private function changeRoles(array $roles): void
    {
        $sequence = DB::getDriverName() === 'sqlite'
            ? DB::table('sqlite_sequence')->where('name', 'users')->value('seq')
            : null;

        Schema::table('users', function (Blueprint $table) use ($roles): void {
            $table->enum('role', $roles)->default('cashier')->change();
        });

        if ($sequence !== null) {
            DB::table('sqlite_sequence')->where('name', 'users')->where('seq', '<', $sequence)->update(['seq' => $sequence]);
        }
    }
};
