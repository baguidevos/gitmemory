<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_proposal_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('ai_proposal_id')
                ->constrained('ai_proposals')
                ->cascadeOnDelete();
            $table->string('event_type');
            $table->string('actor_type');
            $table->string('actor_id')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at');

            $table->index(['ai_proposal_id', 'created_at']);
            $table->index('event_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_proposal_events');
    }
};
