<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('menu_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('category_id')->constrained()->restrictOnDelete();
            $t->string('name');
            $t->text('description')->nullable();
            $t->decimal('price', 10, 2);
            $t->string('image')->nullable();
            $t->boolean('is_available')->default(true);
            $t->timestamps();
            $t->index(['name', 'is_available']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('menu_items');
    }
};
