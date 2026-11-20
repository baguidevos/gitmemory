<?php

declare(strict_types=1);

namespace App\Livewire\Proposals;

use App\Application\Memory\Services\BranchMemoryService;
use App\Application\Proposals\Actions\ApplyAiProposal;
use App\Application\Proposals\Actions\ApproveAiProposal;
use App\Application\Proposals\Actions\RejectAiProposal;
use App\Application\Proposals\Services\ProposalTargetInspector;
use App\Domain\Branches\Models\Branch;
use App\Domain\Notes\Models\Note;
use App\Domain\Proposals\Enums\AiProposalStatus;
use App\Domain\Proposals\Enums\AiProposalType;
use App\Domain\Proposals\Exceptions\ProposalException;
use App\Domain\Proposals\Models\AiProposal;
use App\Domain\Sessions\Models\Session;
use App\Domain\Tasks\Models\Task;
use App\Livewire\Concerns\InteractsWithHumanActor;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Validation de proposition IA')]
final class ProposalShow extends Component
{
    use InteractsWithHumanActor;

    public AiProposal $proposal;

    public string $rejectionReason = '';

    public bool $confirmApproveOpen = false;

    public bool $confirmApplyOpen = false;

    public bool $confirmRejectOpen = false;

    public function mount(AiProposal $proposal): void
    {
        $this->proposal = $proposal;
    }

    public function approve(ApproveAiProposal $approveAiProposal): void
    {
        $actor = $this->requireAuthenticatedHumanActor();

        try {
            $this->proposal = $approveAiProposal->execute($this->proposal, $actor);
            $this->confirmApproveOpen = false;
            $this->notifyToast('Proposition approuvée. Vous pouvez maintenant l’appliquer.');
        } catch (ProposalException $exception) {
            $this->confirmApproveOpen = false;
            $this->proposal->refresh();
            $this->notifyToast(sprintf('[%s] %s', $exception->errorCode->value, $exception->getMessage()), 'error');
        }
    }

    public function apply(ApplyAiProposal $applyAiProposal): void
    {
        $actor = $this->requireAuthenticatedHumanActor();

        try {
            $this->proposal = $applyAiProposal->execute($this->proposal, $actor);
            $this->confirmApplyOpen = false;
            $this->notifyToast('Proposition appliquée aux données métier.');
        } catch (ProposalException $exception) {
            $this->confirmApplyOpen = false;
            $this->proposal->refresh();
            $this->notifyToast(sprintf('[%s] %s', $exception->errorCode->value, $exception->getMessage()), 'error');
        }
    }

    public function reject(RejectAiProposal $rejectAiProposal): void
    {
        $actor = $this->requireAuthenticatedHumanActor();

        $this->validate([
            'rejectionReason' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->proposal = $rejectAiProposal->execute(
                proposal: $this->proposal,
                actor: $actor,
                reason: trim($this->rejectionReason) !== '' ? trim($this->rejectionReason) : null,
            );
            $this->confirmRejectOpen = false;
            $this->rejectionReason = '';
            $this->notifyToast('Proposition rejetée.', 'warning');
        } catch (ProposalException $exception) {
            $this->confirmRejectOpen = false;
            $this->proposal->refresh();
            $this->notifyToast(sprintf('[%s] %s', $exception->errorCode->value, $exception->getMessage()), 'error');
        }
    }

    public function render(
        ProposalTargetInspector $targetInspector,
        BranchMemoryService $branchMemoryService,
    ): View {
        $proposal = $this->proposal->load([
            'agentConnection',
            'events' => static function ($query): void {
                $query->orderBy('created_at');
            },
        ]);

        $obsolescenceReason = in_array($proposal->status, [AiProposalStatus::Pending, AiProposalStatus::Approved], true)
            ? $targetInspector->detectObsolescenceReason($proposal)
            : null;

        return view('livewire.proposals.proposal-show', [
            'proposal' => $proposal,
            'obsolescenceReason' => $obsolescenceReason,
            'diffRows' => $this->buildDiffRows($proposal, $branchMemoryService),
        ]);
    }

    /**
     * @return list<array{field: string, current: string, proposed: string}>
     */
    private function buildDiffRows(AiProposal $proposal, BranchMemoryService $branchMemoryService): array
    {
        $currentState = $this->resolveCurrentTargetState($proposal, $branchMemoryService);
        $rows = [];

        foreach ($proposal->payload as $field => $proposedValue) {
            $rows[] = [
                'field' => (string) $field,
                'current' => $this->formatDiffValue($currentState[$field] ?? null),
                'proposed' => $this->formatDiffValue($proposedValue),
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveCurrentTargetState(AiProposal $proposal, BranchMemoryService $branchMemoryService): array
    {
        return match ($proposal->proposal_type) {
            AiProposalType::BranchMemoryUpdate, AiProposalType::NextAction => $this->resolveBranchMemoryState($proposal->target_id, $branchMemoryService),
            AiProposalType::TaskUpdate => $this->resolveTaskState($proposal->target_id),
            AiProposalType::NoteUpdate => $this->resolveNoteState($proposal->target_id),
            AiProposalType::SessionSummaryUpdate => $this->resolveSessionState($proposal->target_id),
            AiProposalType::TaskCreate, AiProposalType::NoteCreate, AiProposalType::TechnicalDecision => [],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveBranchMemoryState(string $branchId, BranchMemoryService $branchMemoryService): array
    {
        $branch = Branch::query()->whereKey($branchId)->first();

        if ($branch === null) {
            return [];
        }

        $current = $branchMemoryService->getCurrentMemory($branch);

        return $current !== null ? $current->content->toArray() : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveTaskState(string $taskId): array
    {
        $task = Task::query()->whereKey($taskId)->first();

        if ($task === null) {
            return [];
        }

        return [
            'title' => $task->title,
            'description' => $task->description,
            'status' => $task->status->value,
            'priority' => $task->priority !== null ? $task->priority->value : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveNoteState(string $noteId): array
    {
        $note = Note::query()->whereKey($noteId)->first();

        if ($note === null) {
            return [];
        }

        return [
            'title' => $note->title,
            'content' => $note->content,
            'type' => $note->type->value,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveSessionState(string $sessionId): array
    {
        $session = Session::query()->whereKey($sessionId)->first();

        if ($session === null) {
            return [];
        }

        $details = $session->summary_details ?? [];

        return [
            'summary' => $session->summary,
            'next_action' => $session->next_action,
            'problems_encountered' => $details['problems_encountered'] ?? [],
            'decisions_taken' => $details['decisions_taken'] ?? [],
            'completed_tasks' => $details['completed_tasks'] ?? [],
            'remaining_tasks' => $details['remaining_tasks'] ?? [],
        ];
    }

    private function formatDiffValue(mixed $value): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '—';
        }

        if (is_array($value)) {
            $lines = array_map(static fn (mixed $item): string => is_scalar($item) ? (string) $item : '', $value);

            return implode("\n", array_filter($lines, static fn (string $line): bool => $line !== ''));
        }

        return is_scalar($value) ? (string) $value : '—';
    }
}
