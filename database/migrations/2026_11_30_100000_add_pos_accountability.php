<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->unsignedSmallInteger('customer_count')->nullable();
            $table->index(['user_id', 'ordered_at']);
            $table->index(['user_id', 'status']);
        });

        Schema::table('activity_logs', function (Blueprint $table): void {
            // Keep the captured IDs and names even if a staff account is later removed.
            $table->unsignedBigInteger('authorizer_id')->nullable();
            $table->string('authorizer_name')->nullable();
            $table->unsignedBigInteger('initiator_id')->nullable();
            $table->string('initiator_name')->nullable();
            $table->string('order_reference')->nullable();
            $table->json('action_details')->nullable();
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->timestamp('refunded_at')->nullable()->index();
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->string('recorded_by_name')->nullable();
        });

        Schema::create('order_action_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('action', 32);
            $table->string('status', 16)->default('pending');
            $table->unsignedBigInteger('requested_by');
            $table->string('requester_name');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->json('details');
            $table->timestamps();
            $table->index(['status', 'id']);
            $table->index(['order_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_action_requests');
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex(['refunded_at']);
            $table->dropColumn(['refunded_at', 'recorded_by', 'recorded_by_name']);
        });
        Schema::table('activity_logs', function (Blueprint $table): void {
            $table->dropColumn(['authorizer_id', 'authorizer_name', 'initiator_id', 'initiator_name', 'order_reference', 'action_details']);
        });
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'ordered_at']);
            $table->dropIndex(['user_id', 'status']);
            $table->dropColumn('customer_count');
        });
    }
};
