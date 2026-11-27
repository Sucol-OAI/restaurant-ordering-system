<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_deletion_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();
            $table->string('requester_name');
            $table->string('requester_role', 24);
            $table->enum('status', ['pending', 'approved', 'rejected', 'withdrawn'])->default('pending');
            $table->unsignedBigInteger('pending_requester_id')->nullable()
                ->storedAs("CASE WHEN status = 'pending' THEN requester_id ELSE NULL END");
            $table->unique('pending_requester_id', 'one_pending_deletion_per_requester');
            $table->string('outcome', 32)->nullable();
            $table->string('reason', 500)->nullable();
            $table->foreignId('resolver_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('resolver_name')->nullable();
            $table->string('resolver_role', 24)->nullable();
            $table->string('explanation', 300)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->string('email_recipient')->nullable();
            $table->boolean('email_recipient_verified')->default(false);
            $table->string('email_state', 24)->nullable();
            $table->unsignedInteger('email_attempts')->default(0);
            $table->timestamp('email_queued_at')->nullable();
            $table->timestamp('email_attempted_at')->nullable();
            $table->string('email_failure', 120)->nullable();
            $table->timestamps();

            $table->index(['requester_id', 'id'], 'deletion_requester_history');
            $table->index(['status', 'id'], 'deletion_queue_status');
        });

        Schema::table('activity_logs', function (Blueprint $table): void {
            $table->unsignedBigInteger('account_deletion_request_id')->nullable();
            $table->unsignedBigInteger('target_user_id')->nullable();
            $table->string('account_outcome', 32)->nullable();
        });

        DB::table('workspace_revisions')->insert(['resource' => 'account_deletion', 'version' => 0]);
    }

    public function down(): void
    {
        if (DB::table('account_deletion_requests')->exists() ||
            DB::table('activity_logs')->whereIn('action', [
                'staff.deactivated', 'staff.removed',
            ])->exists()) {
            throw new RuntimeException('Keep the account deletion and staff audit history. Roll back application behavior with the additive schema in place.');
        }

        DB::table('workspace_revisions')->where('resource', 'account_deletion')->delete();
        Schema::table('activity_logs', function (Blueprint $table): void {
            $table->dropColumn(['account_deletion_request_id', 'target_user_id', 'account_outcome']);
        });
        Schema::dropIfExists('account_deletion_requests');
    }
};
