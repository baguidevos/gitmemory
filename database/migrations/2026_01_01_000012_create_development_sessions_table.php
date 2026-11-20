<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('development_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('worktree_id')->constrained('worktrees')->cascadeOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('status')->default('active');
            $table->text('objective')->nullable();
            $table->text('summary')->nullable();
            $table->json('summary_details')->nullable();
            $table->text('next_action')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('last_activity_at');
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['worktree_id', 'status']);
            $table->index(['branch_id', 'started_at']);
            $table->index(['status', 'last_activity_at']);
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::statement(
                "CREATE UNIQUE INDEX development_sessions_one_active_per_worktree ON development_sessions(worktree_id) WHERE status = 'active'",
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS development_sessions_one_active_per_worktree');
        }

        Schema::dropIfExists('development_sessions');
    }
};
