<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_connections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('agent_key');
            $table->string('client_name');
            $table->string('client_type')->default('mcp_client');
            $table->string('client_version')->nullable();
            $table->string('transport');
            $table->string('token_id')->nullable();
            $table->string('status')->default('active');
            $table->json('metadata')->nullable();
            $table->timestamp('first_connected_at');
            $table->timestamp('last_activity_at');
            $table->timestamps();

            $table->index(['agent_key', 'transport']);
            $table->index('token_id');
            $table->index('last_activity_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_connections');
    }
};
