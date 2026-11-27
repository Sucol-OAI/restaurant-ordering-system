<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_tables', function (Blueprint $table): void {
            $table->id();
            $table->string('label', 100)->unique();
            $table->string('status', 16)->default('available');
            $table->timestamps();
        });

        Schema::create('menu_item_variants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('menu_item_id')->constrained()->cascadeOnDelete();
            $table->string('label', 50);
            $table->decimal('price', 10, 2);
            $table->unique(['menu_item_id', 'label']);
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignId('restaurant_table_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('table_label', 100)->nullable();
            $table->text('notes')->nullable();
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->string('variant_label', 50)->nullable();
            $table->text('instructions')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn(['variant_label', 'instructions']);
        });
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('restaurant_table_id');
            $table->dropColumn(['table_label', 'notes']);
        });
        Schema::dropIfExists('menu_item_variants');
        Schema::dropIfExists('restaurant_tables');
    }
};
