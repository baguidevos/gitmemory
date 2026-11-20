<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('worktrees', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('repository_id')->constrained('repositories')->cascadeOnDelete();
            $table->text('path');
            $table->string('normalized_path');
            $table->foreignUuid('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('head_commit', 64)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamp('last_scanned_at')->nullable();
            $table->timestamps();

            $table->unique(['repository_id', 'normalized_path']);
            $table->index(['repository_id', 'is_primary']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('worktrees');
    }
};
