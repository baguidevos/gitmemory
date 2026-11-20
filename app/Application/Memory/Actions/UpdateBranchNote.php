<?php

declare(strict_types=1);

namespace App\Application\Memory\Actions;

use App\Application\Memory\Services\MemorySearchService;
use App\Domain\Memory\Exceptions\MemoryException;
use App\Domain\Notes\Enums\NoteType;
use App\Domain\Notes\Models\Note;
use App\Domain\Sessions\Models\Session;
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
        ?Session $session = null,
        bool $clearSession = false,
    ): Note {
        if ($content !== null && trim($content) === '') {
            throw MemoryException::invalidContent('Note content must not be empty.', 'content');
        }

        if ($session !== null && $session->branch_id !== $note->branch_id) {
            throw MemoryException::invalidContent('The specified session does not belong to this note branch.', 'session_id');
        }

        return DB::transaction(function () use ($note, $content, $type, $title, $clearTitle, $session, $clearSession): Note {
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

            if ($clearSession) {
                $updates['session_id'] = null;
            } elseif ($session !== null) {
                $updates['session_id'] = $session->id;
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
