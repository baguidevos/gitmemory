<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_proposals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('agent_connection_id')
                ->nullable()
                ->constrained('agent_connections')
                ->nullOnDelete();
            $table->string('proposal_type');
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status')->default('pending');
            $table->json('payload');
            $table->json('context')->nullable();
            $table->string('target_type');
            $table->uuid('target_id');
            $table->unsignedInteger('expected_version')->nullable();
            $table->string('target_state_hash', 64)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('reviewed_by')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->string('applied_by')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->string('application_error_code')->nullable();
            $table->text('application_error_message')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['target_type', 'target_id']);
            $table->index('agent_connection_id');
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_proposals');
    }
};
