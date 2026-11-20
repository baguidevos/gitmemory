<?php

declare(strict_types=1);

namespace App\Application\Memory\Actions;

use App\Application\Memory\Services\MemorySearchService;
use App\Domain\Memory\Exceptions\MemoryException;
use App\Domain\Notes\Enums\NoteType;
use App\Domain\Notes\Models\Note;
use Illuminate\Support\Facades\DB;

final class UpdateBranchNote
{
    public function __construct(
        private readonly MemorySearchService $searchService,
    ) {}

    public function execute(
        Note $note,
        ?string $content = null,
        ?NoteType $type = null,
        ?string $title = null,
        bool $clearTitle = false,
    ): Note {
        if ($content !== null && trim($content) === '') {
            throw MemoryException::invalidContent('Note content must not be empty.', 'content');
        }

        return DB::transaction(function () use ($note, $content, $type, $title, $clearTitle): Note {
            $updates = [];

            if ($content !== null) {
                $updates['content'] = trim($content);
            }

            if ($type !== null) {
                $updates['type'] = $type;
            }

            if ($clearTitle) {
                $updates['title'] = null;
            } elseif ($title !== null) {
                $updates['title'] = trim($title) !== '' ? trim($title) : null;
            }

            if ($updates !== []) {
                $note->forceFill($updates)->save();
            }

            $note->refresh();
            $this->searchService->indexNote($note);

            return $note;
        });
    }
}
