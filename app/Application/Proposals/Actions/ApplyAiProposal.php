<?php

declare(strict_types=1);

namespace App\Application\Proposals\Actions;

use App\Application\Memory\Actions\AddBranchNote;
use App\Application\Memory\Actions\CreateBranchMemory;
use App\Application\Memory\Actions\CreateBranchTask;
use App\Application\Memory\Actions\UpdateBranchMemory;
use App\Application\Memory\Actions\UpdateBranchNote;
use App\Application\Memory\Actions\UpdateBranchTask;
use App\Application\Memory\Services\BranchMemoryService;
use App\Application\Proposals\Services\ProposalPayloadValidator;
use App\Application\Proposals\Services\ProposalTargetInspector;
use App\Application\Sessions\DTOs\SessionSummaryData;
use App\Application\Sessions\Services\SessionSummaryService;
use App\Domain\Branches\Models\Branch;
use App\Domain\Memory\Enums\MemoryErrorCode;
use App\Domain\Memory\Enums\MemorySource;
use App\Domain\Memory\Exceptions\MemoryException;
use App\Domain\Notes\Enums\NoteType;
use App\Domain\Notes\Models\Note;
use App\Domain\Proposals\Enums\AiProposalStatus;
use App\Domain\Proposals\Enums\AiProposalType;
use App\Domain\Proposals\Exceptions\ProposalException;
use App\Domain\Proposals\Models\AiProposal;
use App\Domain\Proposals\Models\AiProposalEvent;
use App\Domain\Proposals\ValueObjects\ProposalActor;
use App\Domain\Sessions\Models\Session;
use App\Domain\Tasks\Enums\TaskPriority;
use App\Domain\Tasks\Enums\TaskStatus;
use App\Domain\Tasks\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ApplyAiProposal
{
    public function __construct(
        private readonly ProposalPayloadValidator $payloadValidator,
        private readonly ProposalTargetInspector $targetInspector,
        private readonly SupersedeAiProposal $supersedeProposal,
        private readonly BranchMemoryService $branchMemoryService,
        private readonly CreateBranchMemory $createBranchMemory,
        private readonly UpdateBranchMemory $updateBranchMemory,
        private readonly CreateBranchTask $createBranchTask,
        private readonly UpdateBranchTask $updateBranchTask,
        private readonly AddBranchNote $addBranchNote,
        private readonly UpdateBranchNote $updateBranchNote,
        private readonly SessionSummaryService $sessionSummaryService,
    ) {}

    public function execute(AiProposal $proposal, ProposalActor $actor): AiProposal
    {
        if (! $actor->isHuman()) {
            throw ProposalException::unauthorized('Only an authorized human actor can apply an approved proposal.');
        }

        $fresh = AiProposal::query()->with('agentConnection')->whereKey($proposal->id)->first();

        if ($fresh === null) {
            throw ProposalException::targetNotFound('proposal', $proposal->id);
        }

        if ($fresh->status === AiProposalStatus::Applied) {
            throw ProposalException::alreadyApplied($fresh->id);
        }

        if ($fresh->status !== AiProposalStatus::Approved) {
            throw ProposalException::notApproved($fresh->id, $fresh->status->value);
        }

        $obsolescenceReason = $this->targetInspector->detectObsolescenceReason($fresh);

        if ($obsolescenceReason !== null) {
            $this->supersedeProposal->execute($fresh, $obsolescenceReason, $actor);

            throw ProposalException::conflict($fresh->id, $obsolescenceReason);
        }

        $validatedPayload = $this->payloadValidator->validate($fresh->proposal_type, $fresh->payload);

        try {
            return DB::transaction(function () use ($fresh, $validatedPayload, $actor): AiProposal {
                $now = CarbonImmutable::now();
                $claimedRows = AiProposal::query()
                    ->whereKey($fresh->id)
                    ->where('status', AiProposalStatus::Approved->value)
                    ->update([
                        'status' => AiProposalStatus::Applied->value,
                        'applied_at' => $now,
                        'applied_by' => $actor->identifier,
                        'application_error_code' => null,
                        'application_error_message' => null,
                        'updated_at' => $now,
                    ]);

                if ($claimedRows === 0) {
                    throw ProposalException::alreadyApplied($fresh->id);
                }

                $resultMetadata = $this->applyToBusinessAction($fresh, $validatedPayload);

                AiProposalEvent::query()->create([
                    'ai_proposal_id' => $fresh->id,
                    'event_type' => 'applied',
                    'actor_type' => $actor->type,
                    'actor_id' => $actor->identifier,
                    'metadata' => $resultMetadata,
                    'created_at' => $now,
                ]);

                return $fresh->refresh()->load('events');
            });
        } catch (ProposalException $exception) {
            throw $exception;
        } catch (MemoryException $exception) {
            if ($exception->errorCode === MemoryErrorCode::VersionConflict) {
                $this->supersedeProposal->execute($fresh, $exception->getMessage(), $actor);

                throw ProposalException::conflict($fresh->id, $exception->getMessage());
            }

            $this->markFailed($fresh, $actor, $exception->errorCode->value, $exception->getMessage());

            throw ProposalException::applicationFailed($fresh->id, $exception->getMessage(), $exception);
        } catch (Throwable $exception) {
            $this->markFailed($fresh, $actor, 'PROPOSAL_APPLICATION_FAILED', $exception->getMessage());

            throw ProposalException::applicationFailed($fresh->id, $exception->getMessage(), $exception);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyToBusinessAction(AiProposal $proposal, array $payload): array
    {
        $agentKey = $proposal->agentConnection !== null
            ? $proposal->agentConnection->agent_key
            : 'proposal-agent';

        return match ($proposal->proposal_type) {
            AiProposalType::BranchMemoryUpdate => $this->applyBranchMemoryUpdate($proposal, $payload, $agentKey),
            AiProposalType::NextAction => $this->applyNextAction($proposal, $payload, $agentKey),
            AiProposalType::TaskCreate => $this->applyTaskCreate($proposal, $payload),
            AiProposalType::TaskUpdate => $this->applyTaskUpdate($proposal, $payload),
            AiProposalType::NoteCreate => $this->applyNoteCreate($proposal, $payload),
            AiProposalType::NoteUpdate => $this->applyNoteUpdate($proposal, $payload),
            AiProposalType::TechnicalDecision => $this->applyTechnicalDecision($proposal, $payload),
            AiProposalType::SessionSummaryUpdate => $this->applySessionSummaryUpdate($proposal, $payload),
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyBranchMemoryUpdate(AiProposal $proposal, array $payload, string $agentKey): array
    {
        $branch = Branch::query()->whereKey($proposal->target_id)->first();

        if ($branch === null) {
            throw ProposalException::targetNotFound('branch', $proposal->target_id);
        }

        $changeReason = isset($payload['change_reason']) && is_string($payload['change_reason'])
            ? $payload['change_reason']
            : sprintf('Approved proposal: %s', $proposal->title);

        $contentPayload = array_diff_key($payload, array_flip(['change_reason']));
        $current = $this->branchMemoryService->getCurrentMemory($branch);

        if ($current === null && ($proposal->expected_version === null || $proposal->expected_version === 0)) {
            $snapshot = $this->createBranchMemory->execute(
                branch: $branch,
                content: $contentPayload,
                source: MemorySource::Agent,
                changeReason: $changeReason,
                createdByAgent: $agentKey,
            );
        } else {
            $snapshot = $this->updateBranchMemory->execute(
                branch: $branch,
                content: $contentPayload,
                source: MemorySource::Agent,
                changeReason: $changeReason,
                createdByAgent: $agentKey,
                expectedVersion: $proposal->expected_version,
            );
        }

        return ['memory_version' => $snapshot->version];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyNextAction(AiProposal $proposal, array $payload, string $agentKey): array
    {
        $branch = Branch::query()->whereKey($proposal->target_id)->first();

        if ($branch === null) {
            throw ProposalException::targetNotFound('branch', $proposal->target_id);
        }

        $nextAction = is_string($payload['next_action'] ?? null) ? $payload['next_action'] : '';
        $changeReason = isset($payload['change_reason']) && is_string($payload['change_reason'])
            ? $payload['change_reason']
            : sprintf('Approved next action proposal: %s', $proposal->title);

        $current = $this->branchMemoryService->getCurrentMemory($branch);

        if ($current === null) {
            $snapshot = $this->createBranchMemory->execute(
                branch: $branch,
                content: ['next_action' => $nextAction],
                source: MemorySource::Agent,
                changeReason: $changeReason,
                createdByAgent: $agentKey,
            );
        } else {
            $mergedContent = $current->content->toArray();
            $mergedContent['next_action'] = $nextAction;

            $snapshot = $this->updateBranchMemory->execute(
                branch: $branch,
                content: $mergedContent,
                source: MemorySource::Agent,
                changeReason: $changeReason,
                createdByAgent: $agentKey,
                expectedVersion: $proposal->expected_version,
            );
        }

        return ['memory_version' => $snapshot->version];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyTaskCreate(AiProposal $proposal, array $payload): array
    {
        $branch = Branch::query()->whereKey($proposal->target_id)->first();

        if ($branch === null) {
            throw ProposalException::targetNotFound('branch', $proposal->target_id);
        }

        $task = $this->createBranchTask->execute(
            branch: $branch,
            title: is_string($payload['title'] ?? null) ? $payload['title'] : '',
            description: is_string($payload['description'] ?? null) ? $payload['description'] : null,
            status: TaskStatus::Pending,
            priority: is_string($payload['priority'] ?? null) ? TaskPriority::from($payload['priority']) : null,
            source: MemorySource::Agent,
        );

        return ['created_task_id' => $task->id];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyTaskUpdate(AiProposal $proposal, array $payload): array
    {
        $task = Task::query()->whereKey($proposal->target_id)->first();

        if ($task === null) {
            throw ProposalException::targetNotFound('task', $proposal->target_id);
        }

        $updated = $this->updateBranchTask->execute(
            task: $task,
            title: is_string($payload['title'] ?? null) ? $payload['title'] : null,
            description: is_string($payload['description'] ?? null) ? $payload['description'] : null,
            clearDescription: array_key_exists('description', $payload) && $payload['description'] === null,
            status: is_string($payload['status'] ?? null) ? TaskStatus::from($payload['status']) : null,
            priority: is_string($payload['priority'] ?? null) ? TaskPriority::from($payload['priority']) : null,
            clearPriority: array_key_exists('priority', $payload) && $payload['priority'] === null,
        );

        return ['updated_task_id' => $updated->id];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyNoteCreate(AiProposal $proposal, array $payload): array
    {
        $branch = Branch::query()->whereKey($proposal->target_id)->first();

        if ($branch === null) {
            throw ProposalException::targetNotFound('branch', $proposal->target_id);
        }

        $session = isset($payload['session_id']) && is_string($payload['session_id'])
            ? Session::query()->whereKey($payload['session_id'])->first()
            : null;

        $note = $this->addBranchNote->execute(
            branch: $branch,
            content: is_string($payload['content'] ?? null) ? $payload['content'] : '',
            type: is_string($payload['type'] ?? null) ? NoteType::from($payload['type']) : NoteType::General,
            title: is_string($payload['title'] ?? null) ? $payload['title'] : null,
            source: MemorySource::Agent,
            session: $session,
        );

        return ['created_note_id' => $note->id];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyNoteUpdate(AiProposal $proposal, array $payload): array
    {
        $note = Note::query()->whereKey($proposal->target_id)->first();

        if ($note === null) {
            throw ProposalException::targetNotFound('note', $proposal->target_id);
        }

        $updated = $this->updateBranchNote->execute(
            note: $note,
            content: is_string($payload['content'] ?? null) ? $payload['content'] : null,
            type: is_string($payload['type'] ?? null) ? NoteType::from($payload['type']) : null,
            title: is_string($payload['title'] ?? null) ? $payload['title'] : null,
            clearTitle: array_key_exists('title', $payload) && $payload['title'] === null,
        );

        return ['updated_note_id' => $updated->id];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyTechnicalDecision(AiProposal $proposal, array $payload): array
    {
        $branch = Branch::query()->whereKey($proposal->target_id)->first();

        if ($branch === null) {
            throw ProposalException::targetNotFound('branch', $proposal->target_id);
        }

        $session = isset($payload['session_id']) && is_string($payload['session_id'])
            ? Session::query()->whereKey($payload['session_id'])->first()
            : null;

        $note = $this->addBranchNote->execute(
            branch: $branch,
            content: is_string($payload['content'] ?? null) ? $payload['content'] : '',
            type: NoteType::TechnicalDecision,
            title: is_string($payload['title'] ?? null) ? $payload['title'] : null,
            source: MemorySource::Agent,
            session: $session,
        );

        return ['created_decision_note_id' => $note->id];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applySessionSummaryUpdate(AiProposal $proposal, array $payload): array
    {
        $session = Session::query()->whereKey($proposal->target_id)->first();

        if ($session === null) {
            throw ProposalException::targetNotFound('session', $proposal->target_id);
        }

        $updated = $this->sessionSummaryService->updateSummary($session, new SessionSummaryData(
            summary: is_string($payload['summary'] ?? null) ? $payload['summary'] : null,
            problemsEncountered: $this->toStringList($payload['problems_encountered'] ?? []),
            decisionsTaken: $this->toStringList($payload['decisions_taken'] ?? []),
            completedTasks: $this->toStringList($payload['completed_tasks'] ?? []),
            remainingTasks: $this->toStringList($payload['remaining_tasks'] ?? []),
            nextAction: is_string($payload['next_action'] ?? null) ? $payload['next_action'] : null,
        ));

        return ['updated_session_id' => $updated->id];
    }

    private function markFailed(AiProposal $proposal, ProposalActor $actor, string $errorCode, string $message): void
    {
        DB::transaction(function () use ($proposal, $actor, $errorCode, $message): void {
            $now = CarbonImmutable::now();

            AiProposal::query()
                ->whereKey($proposal->id)
                ->where('status', AiProposalStatus::Approved->value)
                ->update([
                    'status' => AiProposalStatus::Failed->value,
                    'application_error_code' => $errorCode,
                    'application_error_message' => $message,
                    'updated_at' => $now,
                ]);

            AiProposalEvent::query()->create([
                'ai_proposal_id' => $proposal->id,
                'event_type' => 'failed',
                'actor_type' => $actor->type,
                'actor_id' => $actor->identifier,
                'metadata' => ['error_code' => $errorCode],
                'created_at' => $now,
            ]);
        });
    }

    /**
     * @return list<string>
     */
    private function toStringList(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter($raw, static fn (mixed $entry): bool => is_string($entry)));
    }
}
