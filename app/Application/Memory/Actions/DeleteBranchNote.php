<?php

declare(strict_types=1);

namespace App\Application\Memory\Actions;

use App\Application\Memory\Services\MemorySearchService;
use App\Domain\Memory\Enums\SearchEntityType;
use App\Domain\Notes\Models\Note;
use Illuminate\Support\Facades\DB;

final class DeleteBranchNote
{
    public function __construct(
        private readonly MemorySearchService $searchService,
    ) {}

    public function execute(Note $note): void
    {
        DB::transaction(function () use ($note): void {
            $noteId = $note->id;
            $note->delete();
            $this->searchService->removeEntity(SearchEntityType::Note, $noteId);
        });
    }
}
