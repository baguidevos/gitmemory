<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repositories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('name');
            $table->text('path');
            $table->string('normalized_path')->unique();
            $table->text('git_directory')->nullable();
            $table->string('default_branch')->nullable();
            $table->text('remote_url')->nullable();
            $table->timestamp('last_scanned_at')->nullable();
            $table->boolean('is_available')->default(true);
            $table->timestamps();

            $table->index(['project_id', 'is_available']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('repositories');
    }
};
