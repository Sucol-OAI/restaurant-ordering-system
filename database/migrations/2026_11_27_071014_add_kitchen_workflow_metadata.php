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
        Schema::table('orders', function (Blueprint $table): void {
            $table->uuid('submission_key')->nullable();
            $table->char('submission_hash', 64)->nullable();
            $table->unique(['user_id', 'submission_key'], 'orders_creator_submission_unique');
            $table->index(['status', 'ordered_at'], 'orders_kitchen_queue_index');
            $table->index(['restaurant_table_id', 'status'], 'orders_table_active_index');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->string('menu_item_name')->nullable();
        });

        Schema::table('activity_logs', function (Blueprint $table): void {
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name')->nullable();
            $table->string('actor_role', 24)->nullable();
            $table->string('previous_status', 16)->nullable();
            $table->string('resulting_status', 16)->nullable();
        });

        Schema::table('notifications', function (Blueprint $table): void {
            $table->string('event_key', 100)->nullable();
            $table->string('audience_role', 24)->nullable();
            $table->timestamp('alert_claimed_at')->nullable();
            $table->unique(['notifiable_id', 'notifiable_type', 'event_key'], 'notifications_recipient_event_unique');
            $table->index(['notifiable_id', 'notifiable_type', 'created_at'], 'notifications_owner_recent_index');
            $table->index(['notifiable_id', 'notifiable_type', 'read_at', 'audience_role'], 'notifications_owner_unread_index');
        });

        Schema::create('workspace_revisions', function (Blueprint $table): void {
            $table->string('resource', 20)->primary();
            $table->unsignedBigInteger('version')->default(0);
        });
        DB::table('workspace_revisions')->insert([['resource' => 'orders'], ['resource' => 'tables']]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // This migration runs before the role contraction during a batch rollback.
        if (DB::table('users')->where('role', 'kitchen_staff')->exists()) {
            throw new RuntimeException('Reassign Kitchen Staff accounts explicitly before rolling back the kitchen workflow.');
        }

        // InnoDB may replace the implicit foreign-key indexes with our composite indexes.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            foreach (['user_id', 'restaurant_table_id'] as $column) {
                if (! Schema::hasIndex('orders', [$column])) {
                    Schema::table('orders', fn (Blueprint $table) => $table->index($column, 'orders_'.$column.'_foreign'));
                }
            }
        }

        Schema::dropIfExists('workspace_revisions');
        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropUnique('notifications_recipient_event_unique');
            $table->dropIndex('notifications_owner_recent_index');
            $table->dropIndex('notifications_owner_unread_index');
            $table->dropColumn(['event_key', 'audience_role', 'alert_claimed_at']);
        });
        Schema::table('activity_logs', function (Blueprint $table): void {
            $table->dropColumn(['order_id', 'actor_id', 'actor_name', 'actor_role', 'previous_status', 'resulting_status']);
        });
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('menu_item_name'));
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropUnique('orders_creator_submission_unique');
            $table->dropIndex('orders_kitchen_queue_index');
            $table->dropIndex('orders_table_active_index');
            $table->dropColumn(['submission_key', 'submission_hash']);
        });
    }
};
