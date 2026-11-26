<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE payments MODIFY COLUMN payment_method VARCHAR(30) NOT NULL');
        } else {
            Schema::table('payments', function (Blueprint $table) {
                $table->string('payment_method', 30)->change();
            });
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->index(['payment_method', 'reference_number'], 'payments_method_reference_idx');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex('payments_method_reference_idx');
        });
    }
};
