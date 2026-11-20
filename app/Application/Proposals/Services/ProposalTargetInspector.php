<?php

declare(strict_types=1);

namespace App\Application\Proposals\Services;

use App\Application\Memory\Services\MemoryVersionService;
use App\Domain\Branches\Models\Branch;
use App\Domain\Notes\Models\Note;
use App\Domain\Proposals\Enums\AiProposalType;
use App\Domain\Proposals\Enums\ProposalTargetType;
use App\Domain\Proposals\Exceptions\ProposalException;
use App\Domain\Proposals\Models\AiProposal;
use App\Domain\Sessions\Models\Session;
use App\Domain\Tasks\Models\Task;

final class ProposalTargetInspector
{
    public function __construct(
        private readonly MemoryVersionService $memoryVersionService,
    ) {}

    /**
     * @return array{expected_version: int|null, state_hash: string|null}
     */
    public function captureTargetBaseline(
        AiProposalType $type,
        ProposalTargetType $targetType,
        string $targetId,
        ?int $providedExpectedVersion = null,
    ): array {
        if ($targetType !== $type->expectedTargetType()) {
            throw ProposalException::payloadInvalid(sprintf(
                'Proposal type "%s" requires target_type "%s", got "%s".',
                $type->value,
                $type->expectedTargetType()->value,
                $targetType->value,
            ));
        }

        return match ($targetType) {
            ProposalTargetType::Branch => $this->captureBranchBaseline($type, $targetId, $providedExpectedVersion),
            ProposalTargetType::Task => [
                'expected_version' => null,
                'state_hash' => $this->computeTaskHash($this->requireTask($targetId)),
            ],
            ProposalTargetType::Note => [
                'expected_version' => null,
                'state_hash' => $this->computeNoteHash($this->requireNote($targetId)),
            ],
            ProposalTargetType::Session => [
                'expected_version' => null,
                'state_hash' => $this->computeSessionHash($this->requireSession($targetId)),
            ],
        };
    }

    public function detectObsolescenceReason(AiProposal $proposal): ?string
    {
        return match ($proposal->target_type) {
            ProposalTargetType::Branch => $this->checkBranchObsolescence($proposal),
            ProposalTargetType::Task => $this->checkTaskObsolescence($proposal),
            ProposalTargetType::Note => $this->checkNoteObsolescence($proposal),
            ProposalTargetType::Session => $this->checkSessionObsolescence($proposal),
        };
    }

    /**
     * @return array{expected_version: int|null, state_hash: string|null}
     */
    private function captureBranchBaseline(
        AiProposalType $type,
        string $branchId,
        ?int $providedExpectedVersion,
    ): array {
        $branch = Branch::query()->whereKey($branchId)->first();

        if ($branch === null) {
            throw ProposalException::targetNotFound('branch', $branchId);
        }

        $requiresVersion = in_array($type, [AiProposalType::BranchMemoryUpdate, AiProposalType::NextAction], true);

        if (! $requiresVersion) {
            return ['expected_version' => null, 'state_hash' => null];
        }

        $latestVersion = $this->memoryVersionService->getLatestVersion($branch);
        $currentVersion = $latestVersion !== null ? $latestVersion->version : 0;

        if ($providedExpectedVersion !== null && $providedExpectedVersion !== $currentVersion) {
            throw ProposalException::conflict(
                'new',
                sprintf('Branch memory is currently at version %d, expected %d.', $currentVersion, $providedExpectedVersion),
            );
        }

        return [
            'expected_version' => $currentVersion,
            'state_hash' => null,
        ];
    }

    private function checkBranchObsolescence(AiProposal $proposal): ?string
    {
        $branch = Branch::query()->whereKey($proposal->target_id)->first();

        if ($branch === null || $branch->isDeleted()) {
            return 'Target branch no longer exists or has been deleted.';
        }

        if ($proposal->expected_version !== null) {
            $latestVersion = $this->memoryVersionService->getLatestVersion($branch);
            $currentVersion = $latestVersion !== null ? $latestVersion->version : 0;

            if ($currentVersion !== $proposal->expected_version) {
                return sprintf(
                    'Branch memory changed from version %d to %d since proposal creation.',
                    $proposal->expected_version,
                    $currentVersion,
                );
            }
        }

        return null;
    }

    private function checkTaskObsolescence(AiProposal $proposal): ?string
    {
        $task = Task::query()->whereKey($proposal->target_id)->first();

        if ($task === null) {
            return 'Target task no longer exists.';
        }

        if ($proposal->target_state_hash !== null && $this->computeTaskHash($task) !== $proposal->target_state_hash) {
            return 'Target task has been modified since proposal creation.';
        }

        return null;
    }

    private function checkNoteObsolescence(AiProposal $proposal): ?string
    {
        $note = Note::query()->whereKey($proposal->target_id)->first();

        if ($note === null) {
            return 'Target note no longer exists.';
        }

        if ($proposal->target_state_hash !== null && $this->computeNoteHash($note) !== $proposal->target_state_hash) {
            return 'Target note has been modified since proposal creation.';
        }

        return null;
    }

    private function checkSessionObsolescence(AiProposal $proposal): ?string
    {
        $session = Session::query()->whereKey($proposal->target_id)->first();

        if ($session === null) {
            return 'Target session no longer exists.';
        }

        if ($proposal->target_state_hash !== null && $this->computeSessionHash($session) !== $proposal->target_state_hash) {
            return 'Target session state has changed since proposal creation.';
        }

        return null;
    }

    private function requireTask(string $taskId): Task
    {
        $task = Task::query()->whereKey($taskId)->first();

        if ($task === null) {
            throw ProposalException::targetNotFound('task', $taskId);
        }

        return $task;
    }

    private function requireNote(string $noteId): Note
    {
        $note = Note::query()->whereKey($noteId)->first();

        if ($note === null) {
            throw ProposalException::targetNotFound('note', $noteId);
        }

        return $note;
    }

    private function requireSession(string $sessionId): Session
    {
        $session = Session::query()->whereKey($sessionId)->first();

        if ($session === null) {
            throw ProposalException::targetNotFound('session', $sessionId);
        }

        return $session;
    }

    private function computeTaskHash(Task $task): string
    {
        return hash('sha256', implode('|', [
            $task->title,
            $task->description ?? '',
            $task->status->value,
            $task->priority !== null ? $task->priority->value : '',
            $task->updated_at->toIso8601String(),
        ]));
    }

    private function computeNoteHash(Note $note): string
    {
        return hash('sha256', implode('|', [
            $note->title ?? '',
            $note->content,
            $note->type->value,
            $note->updated_at->toIso8601String(),
        ]));
    }

    private function computeSessionHash(Session $session): string
    {
        return hash('sha256', implode('|', [
            $session->status->value,
            $session->summary ?? '',
            $session->next_action ?? '',
            $session->ended_at?->toIso8601String() ?? '',
            $session->updated_at->toIso8601String(),
        ]));
    }
}
