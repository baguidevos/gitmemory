<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notes', function (Blueprint $table): void {
            $table->foreignUuid('session_id')
                ->nullable()
                ->after('branch_id')
                ->constrained('development_sessions')
                ->nullOnDelete();

            $table->index('session_id');
        });
    }

    public function down(): void
    {
        Schema::table('notes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('session_id');
        });
    }
};
