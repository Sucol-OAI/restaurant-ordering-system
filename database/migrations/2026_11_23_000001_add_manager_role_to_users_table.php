<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->changeRoles(['admin', 'cashier', 'manager']);
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'manager')->update(['role' => 'cashier']);

        $this->changeRoles(['admin', 'cashier']);
    }

    /**
     * @param  list<string>  $roles
     */
    private function changeRoles(array $roles): void
    {
        // SQLite rebuilds the table and can lose the IDs of previously deleted users.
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
