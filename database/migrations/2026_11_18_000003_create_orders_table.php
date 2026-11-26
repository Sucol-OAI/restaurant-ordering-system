<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('order_number')->unique();
            $t->string('customer_name')->nullable();
            $t->enum('order_type', ['dine_in', 'takeout']);
            $t->decimal('subtotal', 10, 2);
            $t->decimal('discount_amount', 10, 2)->default(0);
            $t->decimal('total_amount', 10, 2);
            $t->enum('status', ['pending', 'preparing', 'ready', 'completed', 'cancelled'])->default('pending');
            $t->timestamp('ordered_at')->useCurrent();
            $t->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
