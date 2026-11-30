<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->changeMethods(['cash', 'debit_card', 'credit_card', 'gcash', 'maya', 'grabpay', 'shopeepay']);
        Schema::table('payments', function (Blueprint $table): void {
            $table->string('card_network', 32)->nullable();
            $table->string('card_last_four', 4)->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('payments')->whereNotIn('payment_method', ['cash', 'gcash'])->exists()) {
            throw new RuntimeException('Keep the expanded payment schema to preserve recorded transactions.');
        }

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn(['card_network', 'card_last_four']);
        });
        $this->changeMethods(['cash', 'gcash']);
    }

    private function changeMethods(array $methods): void
    {
        $sequence = DB::getDriverName() === 'sqlite'
            ? DB::table('sqlite_sequence')->where('name', 'payments')->value('seq')
            : null;

        Schema::table('payments', function (Blueprint $table) use ($methods): void {
            $table->enum('payment_method', $methods)->change();
        });

        if ($sequence !== null) {
            DB::table('sqlite_sequence')->where('name', 'payments')->where('seq', '<', $sequence)->update(['seq' => $sequence]);
        }
    }
};
