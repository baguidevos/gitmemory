<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('repository_id')->constrained('repositories')->cascadeOnDelete();
            $table->string('name');
            $table->text('purpose')->nullable();
            $table->text('description')->nullable();
            $table->string('status')->default('detected');
            $table->string('priority')->nullable();
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('last_activity_at')->nullable();
            $table->string('head_commit', 64)->nullable();
            $table->string('base_branch')->nullable();
            $table->boolean('is_remote')->default(false);
            $table->boolean('is_merged')->default(false);
            $table->timestamp('merged_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();

            $table->unique(['repository_id', 'name']);
            $table->index(['repository_id', 'status']);
            $table->index('last_activity_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
