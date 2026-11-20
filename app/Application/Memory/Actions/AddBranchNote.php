<?php

declare(strict_types=1);

namespace App\Application\Memory\Actions;

use App\Application\Memory\Services\MemorySearchService;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Memory\Exceptions\MemoryException;
use App\Domain\Notes\Enums\NoteType;
use App\Domain\Notes\Models\Note;
use App\Domain\Sessions\Models\Session;
use Illuminate\Support\Facades\DB;

final class AddBranchNote
{
    public function __construct(
        private readonly MemorySearchService $searchService,
    ) {}

    public function execute(
        Branch $branch,
        string $content,
        NoteType $type = NoteType::General,
        ?string $title = null,
        MemorySource $source = MemorySource::Manual,
        ?Session $session = null,
    ): Note {
        $trimmedContent = trim($content);

        if ($trimmedContent === '') {
            throw MemoryException::invalidContent('Note content must not be empty.', 'content');
        }

        if ($session !== null && $session->branch_id !== $branch->id) {
            throw MemoryException::invalidContent('The specified session does not belong to this branch.', 'session_id');
        }

        $normalizedTitle = $title !== null && trim($title) !== '' ? trim($title) : null;

        return DB::transaction(function () use ($branch, $trimmedContent, $type, $normalizedTitle, $source, $session): Note {
            $note = Note::query()->create([
                'branch_id' => $branch->id,
                'session_id' => $session?->id,
                'title' => $normalizedTitle,
                'content' => $trimmedContent,
                'type' => $type,
                'source' => $source,
            ]);

            $this->searchService->indexNote($note, $branch);

            return $note;
        });
    }
}
