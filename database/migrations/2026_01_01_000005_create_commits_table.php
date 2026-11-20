<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commits', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('repository_id')->constrained('repositories')->cascadeOnDelete();
            $table->string('hash', 64);
            $table->string('short_hash', 12);
            $table->text('message');
            $table->string('author_name')->nullable();
            $table->string('author_email')->nullable();
            $table->timestamp('committed_at');
            $table->timestamps();

            $table->unique(['repository_id', 'hash']);
            $table->index(['repository_id', 'committed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commits');
    }
};
