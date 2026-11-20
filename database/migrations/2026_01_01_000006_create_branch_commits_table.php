<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_commits', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignUuid('commit_id')->constrained('commits')->cascadeOnDelete();
            $table->timestamp('observed_at');

            $table->unique(['branch_id', 'commit_id']);
            $table->index(['branch_id', 'observed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_commits');
    }
};
