<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memory_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('content');
            $table->string('source');
            $table->text('change_reason')->nullable();
            $table->string('created_by_agent')->nullable();
            $table->timestamp('created_at');

            $table->unique(['branch_id', 'version']);
            $table->index(['branch_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memory_versions');
    }
};
