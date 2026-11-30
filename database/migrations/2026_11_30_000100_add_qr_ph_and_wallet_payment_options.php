<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PREVIOUS_METHODS = ['cash', 'debit_card', 'credit_card', 'gcash', 'maya', 'grabpay', 'shopeepay'];

    public function up(): void
    {
        $this->changeMethods([...self::PREVIOUS_METHODS, 'qrph', 'gotyme', 'seabank', 'bdo_pay', 'bpi_vybe', 'unionbank']);
        Schema::create('qr_ph_checkouts', function (Blueprint $table): void {
            $table->foreignId('order_id')->primary()->constrained()->cascadeOnDelete();
            $table->uuid('attempt_key')->unique();
            $table->string('intent_id', 100)->nullable()->unique();
            $table->unsignedBigInteger('amount_cents');
        });
    }

    public function down(): void
    {
        if (DB::table('qr_ph_checkouts')->exists() || DB::table('payments')->whereNotIn('payment_method', self::PREVIOUS_METHODS)->exists()) {
            throw new RuntimeException('Keep the payment schema to preserve checkout and payment records.');
        }

        Schema::dropIfExists('qr_ph_checkouts');
        $this->changeMethods(self::PREVIOUS_METHODS);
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
