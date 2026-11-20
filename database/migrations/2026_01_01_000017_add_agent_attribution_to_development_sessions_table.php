<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('development_sessions', function (Blueprint $table): void {
            $table->string('initiated_by')->default('human');
            $table->foreignUuid('agent_connection_id')
                ->nullable()
                ->constrained('agent_connections')
                ->nullOnDelete();

            $table->index('initiated_by');
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS development_sessions_one_active_per_worktree');
            DB::statement(
                "CREATE UNIQUE INDEX development_sessions_one_active_per_worktree ON development_sessions(worktree_id) WHERE status = 'active'",
            );
        }
    }

    public function down(): void
    {
        Schema::table('development_sessions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('agent_connection_id');
            $table->dropColumn('initiated_by');
        });
    }
};
