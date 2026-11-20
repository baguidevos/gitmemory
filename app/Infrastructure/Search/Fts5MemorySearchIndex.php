<?php

declare(strict_types=1);

namespace App\Infrastructure\Search;

use App\Domain\Memory\Enums\SearchEntityType;
use App\Domain\Memory\Exceptions\MemoryException;
use App\Infrastructure\Search\Contracts\MemorySearchIndexInterface;
use App\Infrastructure\Search\DTOs\MemorySearchHit;
use Illuminate\Support\Facades\DB;
use stdClass;

final class Fts5MemorySearchIndex implements MemorySearchIndexInterface
{
    public function upsert(
        SearchEntityType $entityType,
        string $entityId,
        string $branchId,
        string $repositoryId,
        string $title,
        string $body,
    ): void {
        $this->delete($entityType, $entityId);

        DB::insert(
            'INSERT INTO memory_search_index (entity_type, entity_id, branch_id, repository_id, title, body) VALUES (?, ?, ?, ?, ?, ?)',
            [
                $entityType->value,
                $entityId,
                $branchId,
                $repositoryId,
                $title,
                $body,
            ],
        );
    }

    public function delete(SearchEntityType $entityType, string $entityId): void
    {
        DB::delete(
            'DELETE FROM memory_search_index WHERE entity_type = ? AND entity_id = ?',
            [$entityType->value, $entityId],
        );
    }

    public function clear(): void
    {
        DB::delete('DELETE FROM memory_search_index');
    }

    /**
     * @return list<MemorySearchHit>
     */
    public function search(
        string $query,
        ?SearchEntityType $entityType = null,
        ?string $branchId = null,
        ?string $repositoryId = null,
        bool $includeDeletedBranches = false,
        int $limit = 20,
    ): array {
        $matchExpression = $this->buildSafeMatchExpression($query);
        $boundedLimit = max(1, min(100, $limit));

        $whereClauses = ['memory_search_index MATCH ?'];
        $bindings = [$matchExpression];

        if ($entityType !== null) {
            $whereClauses[] = 'memory_search_index.entity_type = ?';
            $bindings[] = $entityType->value;
        }

        if ($branchId !== null) {
            $whereClauses[] = 'memory_search_index.branch_id = ?';
            $bindings[] = $branchId;
        }

        if ($repositoryId !== null) {
            $whereClauses[] = 'memory_search_index.repository_id = ?';
            $bindings[] = $repositoryId;
        }

        if (! $includeDeletedBranches) {
            $whereClauses[] = 'branches.deleted_at IS NULL';
        }

        $bindings[] = $boundedLimit;

        $sql = sprintf(
            "SELECT
                memory_search_index.entity_type,
                memory_search_index.entity_id,
                memory_search_index.branch_id,
                branches.name AS branch_name,
                memory_search_index.repository_id,
                memory_search_index.title,
                snippet(memory_search_index, 5, '[', ']', '...', 18) AS snippet,
                bm25(memory_search_index) AS rank
            FROM memory_search_index
            INNER JOIN branches ON branches.id = memory_search_index.branch_id
            WHERE %s
            ORDER BY rank ASC
            LIMIT ?",
            implode(' AND ', $whereClauses),
        );

        /** @var list<stdClass> $rows */
        $rows = DB::select($sql, $bindings);

        $hits = [];

        foreach ($rows as $row) {
            $type = SearchEntityType::from((string) $row->entity_type);

            $hits[] = new MemorySearchHit(
                entityType: $type,
                entityId: (string) $row->entity_id,
                branchId: (string) $row->branch_id,
                branchName: (string) $row->branch_name,
                repositoryId: (string) $row->repository_id,
                title: (string) $row->title,
                snippet: (string) $row->snippet,
                rank: (float) $row->rank,
            );
        }

        return $hits;
    }

    private function buildSafeMatchExpression(string $rawQuery): string
    {
        $trimmed = trim($rawQuery);

        if ($trimmed === '') {
            throw MemoryException::invalidSearchQuery('Search query must not be empty.');
        }

        $rawTokens = preg_split('/\s+/u', $trimmed) ?: [];
        $quotedTokens = [];

        foreach ($rawTokens as $token) {
            $cleaned = str_replace('"', '', $token);

            if ($cleaned === '') {
                continue;
            }

            $quotedTokens[] = '"'.$cleaned.'"*';
        }

        if ($quotedTokens === []) {
            throw MemoryException::invalidSearchQuery('Search query does not contain any searchable terms.');
        }

        return implode(' AND ', $quotedTokens);
    }
}
