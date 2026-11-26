<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $t->enum('payment_method', ['cash', 'gcash']);
            $t->decimal('amount_received', 10, 2);
            $t->decimal('change_amount', 10, 2)->default(0);
            $t->string('reference_number')->nullable();
            $t->enum('status', ['pending', 'paid', 'failed', 'refunded'])->default('pending');
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
