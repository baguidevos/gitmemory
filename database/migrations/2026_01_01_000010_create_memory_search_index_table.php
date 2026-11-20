<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        DB::statement(<<<'SQL'
            CREATE VIRTUAL TABLE IF NOT EXISTS memory_search_index USING fts5(
                entity_type UNINDEXED,
                entity_id UNINDEXED,
                branch_id UNINDEXED,
                repository_id UNINDEXED,
                title,
                body,
                tokenize='unicode61 remove_diacritics 2'
            )
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        DB::statement('DROP TABLE IF EXISTS memory_search_index');
    }
};
